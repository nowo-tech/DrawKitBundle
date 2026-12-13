# Code inventory — 100% traceability

**Baseline spec**: [`spec.md`](spec.md)  
**Package**: `nowo-tech/draw-kit-bundle`  
**Last audited**: 2026-12-13 (0.1.0, branch `feat/0.1.0`)

Scope: every file under `src/` (PHP classes, interfaces and enums, the Doctrine XML mappings, the translation
catalogues; `src/Testing` ships with the package and counts as production). Audit command: `find src -type f | wc -l`
→ **108**. Requirement IDs are defined in [`spec.md`](spec.md#functional-requirements).

| Source file | Spec section | Requirement IDs |
| --- | --- | --- |
| `src/Application/AssignmentSampler.php` | Algorithm | FR-ALGO-002 |
| `src/Application/AssignmentVerifier.php` | Algorithm | FR-ALGO-003 |
| `src/Application/DrawKitSettings.php` | Bundle and DI | FR-BUNDLE-001 |
| `src/Application/DrawOperations.php` | Operations | FR-OPS-001, FR-OPS-002, FR-OPS-003, FR-OPS-004 |
| `src/Application/DrawOperationsInterface.php` | Operations | FR-OPS-001, FR-OPS-002, FR-OPS-003, FR-OPS-004 |
| `src/Application/ExactCycleSampler.php` | Algorithm | FR-ALGO-002 |
| `src/Application/ExactDerangementSampler.php` | Algorithm | FR-ALGO-002 |
| `src/Application/FeasibilityChecker.php` | Algorithm | FR-ALGO-001 |
| `src/Application/ParticipantGraph.php` | Algorithm | FR-ALGO-001 |
| `src/Application/SampleOutcome.php` | Algorithm | FR-ALGO-002 |
| `src/Bridge/AuditKit/AuditKitDrawAuditSink.php` | Access, events, audit, console | FR-EVENT-001 |
| `src/Domain/Audit/DrawAuditRecord.php` | Access, events, audit, console | FR-EVENT-001 |
| `src/Domain/Draw/Assignment.php` | Domain | FR-DOMAIN-002 |
| `src/Domain/Draw/Draw.php` | Domain | FR-DOMAIN-002 |
| `src/Domain/Draw/DrawAction.php` | Domain | FR-DOMAIN-002 |
| `src/Domain/Draw/DrawAlgorithm.php` | Domain | FR-DOMAIN-002 |
| `src/Domain/Draw/DrawAssignmentList.php` | Domain | FR-DOMAIN-002 |
| `src/Domain/Draw/DrawMode.php` | Domain | FR-DOMAIN-002 |
| `src/Domain/Draw/DrawRequest.php` | Domain | FR-DOMAIN-002 |
| `src/Domain/Draw/DrawResult.php` | Domain | FR-DOMAIN-002 |
| `src/Domain/Draw/DrawStatus.php` | Domain | FR-DOMAIN-002 |
| `src/Domain/Draw/DrawSubject.php` | Domain | FR-DOMAIN-002 |
| `src/Domain/Draw/DrawVersion.php` | Domain | FR-DOMAIN-002 |
| `src/Domain/Draw/DrawVersionStatus.php` | Domain | FR-DOMAIN-002 |
| `src/Domain/Draw/Exclusion.php` | Domain | FR-DOMAIN-002 |
| `src/Domain/Draw/ExclusionSet.php` | Domain | FR-DOMAIN-002 |
| `src/Domain/Draw/ParticipantDrawData.php` | Domain | FR-DOMAIN-002 |
| `src/Domain/Draw/RevealedAssignment.php` | Domain | FR-DOMAIN-002 |
| `src/Domain/Draw/StoredAssignment.php` | Domain | FR-DOMAIN-002 |
| `src/Domain/Event/AssignmentRevealedEvent.php` | Access, events, audit, console | FR-EVENT-001 |
| `src/Domain/Event/DrawConfiguredEvent.php` | Access, events, audit, console | FR-EVENT-001 |
| `src/Domain/Event/DrawParticipantForgottenEvent.php` | Access, events, audit, console | FR-EVENT-001 |
| `src/Domain/Event/DrawPerformedEvent.php` | Access, events, audit, console | FR-EVENT-001 |
| `src/Domain/Event/DrawRedoneEvent.php` | Access, events, audit, console | FR-EVENT-001 |
| `src/Domain/Exception/AccessDeniedException.php` | Domain | FR-DOMAIN-003 |
| `src/Domain/Exception/DrawKitException.php` | Domain | FR-DOMAIN-003 |
| `src/Domain/Exception/DrawNotFoundException.php` | Domain | FR-DOMAIN-003 |
| `src/Domain/Exception/DrawTooConstrainedException.php` | Domain | FR-DOMAIN-003 |
| `src/Domain/Exception/IdempotencyKeyReusedException.php` | Domain | FR-DOMAIN-003 |
| `src/Domain/Exception/InfeasibleDrawException.php` | Domain | FR-DOMAIN-003 |
| `src/Domain/Exception/InvalidParticipantsException.php` | Domain | FR-DOMAIN-003 |
| `src/Domain/Exception/InvalidValueException.php` | Domain | FR-DOMAIN-003 |
| `src/Domain/Exception/NoAssignmentException.php` | Domain | FR-DOMAIN-003 |
| `src/Domain/Exception/NotEnoughParticipantsException.php` | Domain | FR-DOMAIN-003 |
| `src/Domain/Exception/RedrawNotConfirmedException.php` | Domain | FR-DOMAIN-003 |
| `src/Domain/Exception/StaleDrawVersionException.php` | Domain | FR-DOMAIN-003 |
| `src/Domain/Model/ActorRef.php` | Domain | FR-DOMAIN-001 |
| `src/Domain/Model/DrawId.php` | Domain | FR-DOMAIN-001 |
| `src/Domain/Model/DrawScope.php` | Domain | FR-DOMAIN-001 |
| `src/Domain/Model/ExactText.php` | Domain | FR-DOMAIN-001 |
| `src/Domain/Model/ExchangeDate.php` | Domain | FR-DOMAIN-001 |
| `src/Domain/Model/IdempotencyKey.php` | Domain | FR-DOMAIN-001 |
| `src/Domain/Model/Money.php` | Domain | FR-DOMAIN-001 |
| `src/Domain/Model/ParticipantRef.php` | Domain | FR-DOMAIN-001 |
| `src/Domain/Port/AssignmentCipherInterface.php` | Bundle and DI | FR-BUNDLE-002 |
| `src/Domain/Port/DrawAccessGateInterface.php` | Access, events, audit, console | FR-ACCESS-001 |
| `src/Domain/Port/DrawAuditSinkInterface.php` | Access, events, audit, console | FR-EVENT-001 |
| `src/Domain/Port/DrawKitAccessCheckerInterface.php` | Access, events, audit, console | FR-ACCESS-001 |
| `src/Domain/Port/DrawScopeResolverInterface.php` | Bundle and DI | FR-BUNDLE-002 |
| `src/Domain/Port/DrawStoreInterface.php` | Storage and concurrency | FR-STORAGE-001 |
| `src/Domain/Port/IdGeneratorInterface.php` | Bundle and DI | FR-BUNDLE-002 |
| `src/Domain/Port/ParticipantDirectoryInterface.php` | Bundle and DI | FR-BUNDLE-002 |
| `src/Domain/Port/RandomSourceInterface.php` | Algorithm | FR-ALGO-002 |
| `src/Domain/Port/WriteRunnerInterface.php` | Storage and concurrency | FR-CONC-001 |
| `src/Infrastructure/Dbal/ConnectionOnlyRegistry.php` | Storage and concurrency | FR-CONC-001 |
| `src/Infrastructure/Dbal/DbalDrawStore.php` | Storage and concurrency | FR-STORAGE-001 |
| `src/Infrastructure/Dbal/DbalSql.php` | Storage and concurrency | FR-STORAGE-001 |
| `src/Infrastructure/Dbal/DbalWriteRunner.php` | Storage and concurrency | FR-CONC-001 |
| `src/Infrastructure/Dbal/TableNames.php` | Storage and concurrency | FR-STORAGE-001 |
| `src/Infrastructure/Doctrine/Entity/DrawAssignmentRow.php` | Storage and concurrency | FR-STORAGE-001 |
| `src/Infrastructure/Doctrine/Entity/DrawRow.php` | Storage and concurrency | FR-STORAGE-001 |
| `src/Infrastructure/Doctrine/Entity/DrawVersionRow.php` | Storage and concurrency | FR-STORAGE-001 |
| `src/Infrastructure/Doctrine/SchemaMetadataListener.php` | Storage and concurrency | FR-STORAGE-001 |
| `src/Infrastructure/Random/CsprngRandomSource.php` | Algorithm | FR-ALGO-002 |
| `src/Infrastructure/Support/AnyScopeResolver.php` | Bundle and DI | FR-BUNDLE-002 |
| `src/Infrastructure/Support/IdentityParticipantDirectory.php` | Bundle and DI | FR-BUNDLE-002 |
| `src/Infrastructure/Support/PsrLogAuditSink.php` | Access, events, audit, console | FR-EVENT-001 |
| `src/Infrastructure/Support/UuidV7IdGenerator.php` | Bundle and DI | FR-BUNDLE-002 |
| `src/Infrastructure/Symfony/Command/CommandSupport.php` | Access, events, audit, console | FR-CONSOLE-001 |
| `src/Infrastructure/Symfony/Command/ForgetParticipantCommand.php` | Access, events, audit, console | FR-CONSOLE-001 |
| `src/Infrastructure/Symfony/Command/PurgeCommand.php` | Access, events, audit, console | FR-CONSOLE-001 |
| `src/Infrastructure/Symfony/Command/StatusCommand.php` | Access, events, audit, console | FR-CONSOLE-001 |
| `src/Infrastructure/Symfony/DependencyInjection/Compiler/AuditSinkPass.php` | Bundle and DI | FR-BUNDLE-001, FR-BUNDLE-002 |
| `src/Infrastructure/Symfony/DependencyInjection/Compiler/RandomSourcePass.php` | Bundle and DI | FR-BUNDLE-001, FR-BUNDLE-002 |
| `src/Infrastructure/Symfony/DependencyInjection/ConfigurationTree.php` | Bundle and DI | FR-BUNDLE-001, FR-BUNDLE-002 |
| `src/Infrastructure/Symfony/DependencyInjection/Requirement.php` | Bundle and DI | FR-BUNDLE-001, FR-BUNDLE-002 |
| `src/Infrastructure/Symfony/DependencyInjection/ServiceDefinitions.php` | Bundle and DI | FR-BUNDLE-001, FR-BUNDLE-002 |
| `src/Infrastructure/Symfony/Event/DrawAccessCheckEvent.php` | Access, events, audit, console | FR-ACCESS-001 |
| `src/Infrastructure/Symfony/Event/DrawKitEvents.php` | Access, events, audit, console | FR-ACCESS-001 |
| `src/Infrastructure/Symfony/Security/AllowAllDrawKitAccessChecker.php` | Access, events, audit, console | FR-ACCESS-001 |
| `src/Infrastructure/Symfony/Security/DenyAllDrawKitAccessChecker.php` | Access, events, audit, console | FR-ACCESS-001 |
| `src/Infrastructure/Symfony/Security/DrawKitGuard.php` | Access, events, audit, console | FR-ACCESS-001 |
| `src/Infrastructure/Symfony/Security/DrawKitVoter.php` | Access, events, audit, console | FR-ACCESS-001 |
| `src/NowoDrawKitBundle.php` | Bundle and DI | FR-BUNDLE-001, FR-BUNDLE-002 |
| `src/Resources/config/doctrine/DrawAssignmentRow.orm.xml` | Storage and concurrency | FR-STORAGE-001 |
| `src/Resources/config/doctrine/DrawRow.orm.xml` | Storage and concurrency | FR-STORAGE-001 |
| `src/Resources/config/doctrine/DrawVersionRow.orm.xml` | Storage and concurrency | FR-STORAGE-001 |
| `src/Resources/translations/NowoDrawKitBundle.ca.yaml` | Access, events, audit, console | FR-I18N-001 |
| `src/Resources/translations/NowoDrawKitBundle.de.yaml` | Access, events, audit, console | FR-I18N-001 |
| `src/Resources/translations/NowoDrawKitBundle.en.yaml` | Access, events, audit, console | FR-I18N-001 |
| `src/Resources/translations/NowoDrawKitBundle.es.yaml` | Access, events, audit, console | FR-I18N-001 |
| `src/Resources/translations/NowoDrawKitBundle.eu.yaml` | Access, events, audit, console | FR-I18N-001 |
| `src/Resources/translations/NowoDrawKitBundle.fr.yaml` | Access, events, audit, console | FR-I18N-001 |
| `src/Resources/translations/NowoDrawKitBundle.gl.yaml` | Access, events, audit, console | FR-I18N-001 |
| `src/Resources/translations/NowoDrawKitBundle.it.yaml` | Access, events, audit, console | FR-I18N-001 |
| `src/Resources/translations/NowoDrawKitBundle.nl.yaml` | Access, events, audit, console | FR-I18N-001 |
| `src/Resources/translations/NowoDrawKitBundle.pt.yaml` | Access, events, audit, console | FR-I18N-001 |
| `src/Testing/SeededRandomSource.php` | Access, events, audit, console | FR-TESTING-001 |
