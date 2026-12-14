<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Tests\Integration\Security;

use Nowo\DrawKitBundle\Domain\Draw\DrawAction;
use Nowo\DrawKitBundle\Domain\Draw\DrawRequest;
use Nowo\DrawKitBundle\Domain\Draw\DrawSubject;
use Nowo\DrawKitBundle\Domain\Exception\AccessDeniedException;
use Nowo\DrawKitBundle\Domain\Model\ActorRef;
use Nowo\DrawKitBundle\Domain\Model\DrawScope;
use Nowo\DrawKitBundle\Domain\Model\ParticipantRef;
use Nowo\DrawKitBundle\Infrastructure\Symfony\Event\DrawAccessCheckEvent;
use Nowo\DrawKitBundle\Infrastructure\Symfony\Security\AllowAllDrawKitAccessChecker;
use Nowo\DrawKitBundle\Infrastructure\Symfony\Security\DenyAllDrawKitAccessChecker;
use Nowo\DrawKitBundle\Infrastructure\Symfony\Security\DrawKitGuard;
use Nowo\DrawKitBundle\Tests\Integration\Kernel\KernelTestCase;
use PHPUnit\Framework\Attributes\Test;
use stdClass;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\User\InMemoryUser;

/**
 * The guard, the voter and the access-check event with SecurityBundle (contract section 12).
 */
final class SecurityTest extends KernelTestCase
{
    private function login(string $name, string $role): void
    {
        $user = new InMemoryUser($name, null, [$role]);
        $this->service('security.token_storage', TokenStorageInterface::class)->setToken(new UsernamePasswordToken($user, 'main', [$role]));
    }

    private function can(string $attribute, mixed $subject): bool
    {
        return $this->service('security.authorization_checker', AuthorizationCheckerInterface::class)->isGranted($attribute, $subject);
    }

    #[Test]
    public function theVoterAsksTheHostCheckerAndTheListener(): void
    {
        $this->boot([], ['security' => true], 'ddd');
        $subject = new DrawSubject(new DrawScope('team', 't1'));
        $this->login('org', 'ROLE_ORGANIZER');
        self::assertTrue($this->can('DRAW_RUN', $subject));
        self::assertFalse($this->can('DRAW_VIEW_ALL', $subject), 'off unless organizer_can_view_all');
        self::assertFalse($this->can('DRAW_UNKNOWN', $subject));
        self::assertFalse($this->can('DRAW_RUN', new stdClass()));

        $this->login('alice', 'ROLE_USER');
        self::assertFalse($this->can('DRAW_RUN', $subject));
        self::assertTrue($this->can('DRAW_REVEAL', $subject));
        $this->listener()->grant = ['alice'];
        self::assertTrue($this->can('DRAW_RUN', $subject));
        $this->listener()->deny = ['alice'];
        self::assertFalse($this->can('DRAW_REVEAL', $subject), 'a deny sticks over a grant');
        $event = $this->listener()->seen[0];
        self::assertSame(DrawAction::Run, $event->action);
        self::assertTrue($event->defaultGranted);
        self::assertFalse($event->isDenied());
    }

    #[Test]
    public function theOperationsUseTheLoggedInUser(): void
    {
        $this->boot(['security' => ['organizer_can_view_all' => true]], ['security' => true], 'ddd');
        $this->login('org', 'ROLE_ORGANIZER');
        $operations = $this->operations();
        $draw       = $operations->configure(new DrawScope('team', 't1'), new ActorRef('org'));
        $operations->run(new DrawRequest($draw->id, [new ParticipantRef('p-alice'), new ParticipantRef('p-bob')], new ActorRef('org')));
        self::assertCount(2, $operations->viewAll($draw->id, new ActorRef('org'))->assignments);
        self::assertTrue($this->can('DRAW_VIEW_ALL', $draw->subject()));

        $this->login('alice', 'ROLE_USER');
        self::assertSame('p-bob', $operations->revealOwn($draw->id, new ActorRef('alice'))->recipient->value);
        $this->expectException(AccessDeniedException::class);
        $operations->viewAll($draw->id, new ActorRef('alice'));
    }

    #[Test]
    public function aUserTheCheckerCannotMapIsRefused(): void
    {
        $this->boot([], ['security' => true], schema: false);
        $this->login('org', 'ROLE_ORGANIZER');
        $this->listener()->grant = ['org'];
        self::assertFalse($this->can('DRAW_RUN', new DrawSubject(new DrawScope('plan', 'p1'))), 'deny-all maps no actor');
    }

    #[Test]
    public function aLoggedInUserCannotActAsAnotherActor(): void
    {
        // QDA-7: with a user in the token, the passed actor must be the user's own actor.
        $this->boot([], ['security' => true], 'ddd');
        $this->login('alice', 'ROLE_ORGANIZER');
        $guard   = $this->service(DrawKitGuard::class, DrawKitGuard::class);
        $subject = new DrawSubject(new DrawScope('plan', 'p1'));
        self::assertTrue($guard->isGranted(DrawAction::Run, $subject, new ActorRef('alice')));
        self::assertFalse($guard->isGranted(DrawAction::Run, $subject, new ActorRef('bob')));
        self::assertFalse($guard->isGranted(DrawAction::Reveal, $subject, new ActorRef('bob')));
    }

    #[Test]
    public function theShippedCheckers(): void
    {
        $subject = new DrawSubject(new DrawScope('plan', 'p1'));
        $deny    = new DenyAllDrawKitAccessChecker();
        self::assertFalse($deny->can(new InMemoryUser('a', null), DrawAction::Run, $subject));
        self::assertFalse($deny->canForActor(new ActorRef('a'), DrawAction::Run, $subject));
        self::assertNull($deny->actorFor(new InMemoryUser('a', null)));

        $allow = new AllowAllDrawKitAccessChecker();
        self::assertTrue($allow->can(null, DrawAction::Run, $subject));
        self::assertTrue($allow->canForActor(new ActorRef('a'), DrawAction::Run, $subject));
        self::assertSame('a', $allow->actorFor(new InMemoryUser('a', null))?->value);
        self::assertNull($allow->actorFor(new stdClass()));
    }

    #[Test]
    public function theEventAlone(): void
    {
        $event = new DrawAccessCheckEvent(DrawAction::Reveal, new DrawSubject(new DrawScope('plan', 'p1')), new ActorRef('a'), null, false);
        self::assertFalse($event->isGranted());
        $event->grant();
        self::assertTrue($event->isGranted());
        $event->deny();
        $event->grant();
        self::assertFalse($event->isGranted());
        self::assertTrue($event->isDenied());
    }

    #[Test]
    public function theGuardWithoutSecurityBundleUsesTheActor(): void
    {
        $this->boot([], [], 'ddd', false);
        $guard   = $this->service(DrawKitGuard::class, DrawKitGuard::class);
        $subject = new DrawSubject(new DrawScope('team', 't1'));
        self::assertTrue($guard->isGranted(DrawAction::ViewStatus, $subject, ActorRef::system()));
        self::assertFalse($guard->isGranted(DrawAction::Run, $subject, ActorRef::system()));
    }
}
