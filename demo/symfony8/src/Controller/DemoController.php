<?php

declare(strict_types=1);

namespace App\Controller;

use App\Draw\DemoGroup;
use App\Form\DrawType;
use App\Form\LoginType;
use App\Form\RevealType;
use LogicException;
use Nowo\DrawKitBundle\Application\DrawOperationsInterface;
use Nowo\DrawKitBundle\Domain\Draw\Draw;
use Nowo\DrawKitBundle\Domain\Draw\DrawMode;
use Nowo\DrawKitBundle\Domain\Draw\DrawRequest;
use Nowo\DrawKitBundle\Domain\Draw\DrawSubject;
use Nowo\DrawKitBundle\Domain\Draw\ExclusionSet;
use Nowo\DrawKitBundle\Domain\Exception\DrawKitException;
use Nowo\DrawKitBundle\Domain\Exception\NoAssignmentException;
use Nowo\DrawKitBundle\Domain\Model\ActorRef;
use Nowo\DrawKitBundle\Domain\Model\ExchangeDate;
use Nowo\DrawKitBundle\Domain\Model\Money;
use Nowo\DrawKitBundle\Domain\Model\ParticipantRef;
use Nowo\DrawKitBundle\Domain\Port\DrawStoreInterface;
use Nowo\UiKitBundle\View\AuthPage;
use Nowo\UiKitBundle\View\FormPage;
use Nowo\UiKitBundle\View\PageHeader;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;
use Symfony\Contracts\Translation\TranslatorInterface;

use function intdiv;
use function is_array;
use function is_int;
use function is_numeric;
use function is_string;
use function sprintf;

/**
 * Demo pages. Bundle 0.1.0 has no controllers: like the first consumer app's `PUT /plans/{id}/draw` and `GET /plans/{id}/draw/me`,
 * the host exposes the bundle's application operations ({@see DrawOperationsInterface}) on its own routes, with its own
 * access mapping ({@see \App\Draw\DemoAccessChecker}) and participant directory.
 */
final class DemoController extends AbstractController
{
    /** UiKit's form theme (checkbox groups, rows, help texts). */
    private const FORM_THEME = '@NowoUiKit/form/nowo_ui_layout.html.twig';

    /**
     * Builds the controller.
     */
    public function __construct(
        private readonly DrawOperationsInterface $draws,
        private readonly DrawStoreInterface $store,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/', name: 'demo_home', methods: ['GET'])]
    public function home(Request $request): Response
    {
        $draw   = $this->store->findByScope(DemoGroup::scope())[0] ?? null;
        $status = null;
        $actor  = $this->actor();
        if ($draw instanceof Draw && $actor instanceof ActorRef) {
            try {
                $status = $this->draws->status($draw->id, $actor);
            } catch (DrawKitException $e) {
                $this->fail($e);
            }
        }

        return $this->render('demo/home.html.twig', [
            'status'    => $status,
            'drawn'     => $draw instanceof Draw && $draw->isDrawn(),
            'members'   => DemoGroup::MEMBERS,
            'organizer' => $this->isGranted('DRAW_CONFIGURE', new DrawSubject(DemoGroup::scope())),
            'worker'    => $request->server->has('FRANKENPHP_WORKER'),
        ]);
    }

    #[Route('/organizer', name: 'demo_organizer', methods: ['GET', 'POST'])]
    public function organizer(Request $request): Response
    {
        $this->denyAccessUnlessGranted('DRAW_CONFIGURE', new DrawSubject(DemoGroup::scope()));
        $actor = $this->actor() ?? throw $this->createAccessDeniedException();
        $draw  = $this->store->findByScope(DemoGroup::scope())[0] ?? null;
        $form  = $this->createForm(DrawType::class, [
            'participants'     => DemoGroup::MEMBERS,
            'budget'           => $draw?->budget !== null ? intdiv($draw->budget->minor, 100) : 20,
            'date'             => $draw?->date?->value,
            'mode'             => ($draw?->mode ?? DrawMode::Derangement)->value,
            'couples'          => [],
            'confirm_redraw'   => false,
            'expected_version' => (string) ($draw?->currentVersion ?? 0),
        ], ['attr' => ['data-testid' => 'draw-form']]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array<string, mixed> $data */
            $data = $form->getData();
            try {
                $result = $this->run($actor, $data);
                $this->addFlash('success', sprintf('Draw done: version %d, %d participants. Every member can now reveal their own recipient.', $result[0], $result[1]));
                if ($result[2]) {
                    $this->addFlash('warning', 'Small group: with two or three people everybody can deduce the whole draw.');
                }

                return $this->redirectToRoute('demo_home');
            } catch (DrawKitException $e) {
                $this->fail($e);

                return $this->redirectToRoute('demo_organizer');
            }
        }

        return $this->render('@NowoUiKit/page/form.html.twig', ['page' => new FormPage(
            new PageHeader('Organize the draw', null !== $draw && $draw->isDrawn()
                ? sprintf('Version %d is current. Running again needs the redo confirmation and invalidates it.', $draw->currentVersion)
                : 'Choose who takes part, the budget, the date and the couples to keep apart, then run the draw.'),
            $form->createView(),
            $draw?->isDrawn() ? 'Redo the draw' : 'Run the draw',
            $this->generateUrl('demo_home'),
            'Cancel',
            formThemes: [self::FORM_THEME],
            formAttributes: ['data-turbo' => 'false', 'data-testid' => 'draw-form'],
        )]);
    }

    #[Route('/reveal', name: 'demo_reveal', methods: ['GET', 'POST'])]
    public function reveal(Request $request): Response
    {
        $this->denyAccessUnlessGranted('DRAW_REVEAL', new DrawSubject(DemoGroup::scope()));
        $actor = $this->actor() ?? throw $this->createAccessDeniedException();
        $form  = $this->createForm(RevealType::class);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $draw = $this->store->findByScope(DemoGroup::scope())[0] ?? null;
            try {
                if (!$draw instanceof Draw) {
                    throw new NoAssignmentException();
                }
                $revealed = $this->draws->revealOwn($draw->id, $actor);
            } catch (DrawKitException $e) {
                $this->fail($e);

                return $this->redirectToRoute('demo_reveal');
            }
            $response = $this->render('demo/revealed.html.twig', ['revealed' => $revealed]);
            // The recipient is personal and private: never cached, never shared.
            $response->headers->set('Cache-Control', 'no-store, private');

            return $response;
        }

        return $this->render('@NowoUiKit/page/form.html.twig', ['page' => new FormPage(
            new PageHeader('Your recipient', 'Only you see it, only after you ask. The organizer cannot see it either.'),
            $form->createView(),
            'Reveal my recipient',
            $this->generateUrl('demo_home'),
            'Back',
            formThemes: [self::FORM_THEME],
            formAttributes: ['data-turbo' => 'false', 'data-testid' => 'reveal-form'],
        )]);
    }

    #[Route('/login', name: 'demo_login', methods: ['GET', 'POST'])]
    public function login(AuthenticationUtils $auth): Response
    {
        $form  = $this->createForm(LoginType::class, null, [
            'action'        => $this->generateUrl('demo_login'),
            'last_username' => $auth->getLastUsername(),
            'target_path'   => $this->generateUrl('demo_home'),
        ]);
        $error = $auth->getLastAuthenticationError();

        return $this->render('@NowoUiKit/page/auth.html.twig', ['page' => new AuthPage(
            'Sign in',
            $form->createView(),
            'Demo users: org (organizer) and the members alice, bob, carol, dan and eve. Password "demo".',
            'Draw Kit demo',
            $error !== null ? 'The username or password is incorrect.' : null,
            'Sign in',
            formAttributes: ['data-turbo' => 'false', 'data-testid' => 'login-form'],
            documentTitle: 'Sign in',
        )], new Response(status: $error !== null ? 401 : 200));
    }

    #[Route('/logout', name: 'demo_logout', methods: ['GET'])]
    public function logout(): never
    {
        throw new LogicException('Handled by the firewall.');
    }

    /**
     * Configures the scope's draw with the form data and runs (or redoes) it.
     *
     * @param array<string, mixed> $data
     *
     * @return array{int, int, bool} version, participant count, inferable
     */
    private function run(ActorRef $actor, array $data): array
    {
        $budget = is_int($data['budget'] ?? null) ? new Money($data['budget'] * 100, 'EUR') : null;
        $date   = is_string($data['date'] ?? null) && '' !== $data['date'] ? new ExchangeDate($data['date']) : null;
        $mode   = DrawMode::from(is_string($data['mode'] ?? null) ? $data['mode'] : DrawMode::Derangement->value);
        $draw   = $this->draws->configure(DemoGroup::scope(), $actor, $budget, $date, $mode);

        $participants = [];
        foreach (is_array($data['participants'] ?? null) ? $data['participants'] : [] as $member) {
            $participants[] = new ParticipantRef((string) $member);
        }
        $exclusions = ExclusionSet::none();
        foreach (is_array($data['couples'] ?? null) ? $data['couples'] : [] as $couple) {
            [$a, $b] = DemoGroup::COUPLES[$couple] ?? throw $this->createNotFoundException();
            $exclusions = $exclusions->symmetric(new ParticipantRef($a), new ParticipantRef($b));
        }
        $expected = is_numeric($data['expected_version'] ?? null) ? (int) $data['expected_version'] : 0;
        $result   = $this->draws->run(new DrawRequest($draw->id, $participants, $actor, $expected, true === ($data['confirm_redraw'] ?? false), $exclusions));

        return [$result->version, $result->participantCount, $result->inferable];
    }

    /**
     * The signed-in user as a draw actor.
     */
    private function actor(): ?ActorRef
    {
        $user = $this->getUser();

        return null !== $user ? new ActorRef($user->getUserIdentifier()) : null;
    }

    /**
     * A refused operation as a flash message: the bundle's static, translated message with its code (never a pair).
     */
    private function fail(DrawKitException $e): void
    {
        $this->addFlash('error', sprintf('[%s] %s', $e->errorCode(), $this->translator->trans($e->messageKey(), [], 'NowoDrawKitBundle')));
    }
}
