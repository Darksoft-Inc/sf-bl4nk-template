<?php

namespace App\Tests\Unit;

use App\Action\Action;
use App\Action\ActionCompilerPass;
use App\Action\ActionContext;
use App\Action\ActionContract;
use App\Action\ActionRegistry;
use App\Action\ActionRuleInterface;
use App\Action\CostSourceInterface;
use App\Action\Refusal;
use App\Entity\User;
use App\Reference\Reference;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Form\AbstractType;

final class ActionCompilerPassTest extends TestCase
{
    public function testCollectsDeclarationsAndTagsTheServices(): void
    {
        $container = new ContainerBuilder();
        $this->registerRuleAndCostSource($container);
        $container->register(ValidAction::class, ValidAction::class);

        (new ActionCompilerPass())->process($container);

        /**
         * The exact array shape the pass hands to the registry.
         *
         * @var list<array<string, mixed>> $rows
         */
        $rows = $container->getDefinition(ActionRegistry::class)->getArgument(0);
        self::assertCount(1, $rows);

        $row = $rows[0];
        self::assertSame('demo.valid', $row['slug']);
        self::assertSame(ValidAction::class, $row['service']);
        self::assertSame('ROLE_USER', $row['role']);
        self::assertSame('App\Tests\Unit\SurveyInput', $row['input']);
        self::assertSame(SurveyFormType::class, $row['form']);
        self::assertSame('bi:check', $row['icon']);
        self::assertSame('points', $row['costSource']);
        self::assertTrue($row['callback']);
        self::assertSame(['always-passes'], $row['rules']);
        self::assertNull($row['subject']);

        self::assertTrue($container->getDefinition(ValidAction::class)->hasTag('app.action'));
    }

    public function testRejectsADuplicateSlug(): void
    {
        $container = new ContainerBuilder();
        $this->registerRuleAndCostSource($container);
        $container->register(ValidAction::class, ValidAction::class);
        $container->register(DuplicateAction::class, DuplicateAction::class);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('carry the same slug "demo.valid"');

        (new ActionCompilerPass())->process($container);
    }

    public function testRejectsAnInvalidSlug(): void
    {
        $container = new ContainerBuilder();
        $this->registerRuleAndCostSource($container);
        $container->register(BadSlugAction::class, BadSlugAction::class);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('carries the slug "Bad Slug", which breaks the slug rule');

        (new ActionCompilerPass())->process($container);
    }

    public function testRejectsAnInvalidRole(): void
    {
        $container = new ContainerBuilder();
        $this->registerRuleAndCostSource($container);
        $container->register(BadRoleAction::class, BadRoleAction::class);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('carries the role "role_user", which breaks the role rule');

        (new ActionCompilerPass())->process($container);
    }

    public function testRejectsAServiceWithoutTheContract(): void
    {
        $container = new ContainerBuilder();
        $this->registerRuleAndCostSource($container);
        $container->register(NoContractAction::class, NoContractAction::class);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('which does not implement App\Action\ActionContract');

        (new ActionCompilerPass())->process($container);
    }

    public function testRejectsAMissingReferencePage(): void
    {
        $container = new ContainerBuilder();
        $this->registerRuleAndCostSource($container);
        $container->register(NoReferenceAction::class, NoReferenceAction::class);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('needs one Reference attribute with the same slug');

        (new ActionCompilerPass())->process($container);
    }

    public function testRejectsASubjectThatIsNoEntity(): void
    {
        $container = new ContainerBuilder();
        $this->registerRuleAndCostSource($container);
        $container->register(BadSubjectAction::class, BadSubjectAction::class);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('cites the subject "DateTime", which is no entity');

        (new ActionCompilerPass())->process($container);
    }

    public function testRejectsAnUnknownSubject(): void
    {
        $container = new ContainerBuilder();
        $this->registerRuleAndCostSource($container);
        $container->register(UnknownSubjectAction::class, UnknownSubjectAction::class);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('cites the subject "App\NoSuchSubject", which does not exist');

        (new ActionCompilerPass())->process($container);
    }

    public function testRejectsAnUnknownInput(): void
    {
        $container = new ContainerBuilder();
        $this->registerRuleAndCostSource($container);
        $container->register(UnknownInputAction::class, UnknownInputAction::class);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('cites the input "App\NoSuchInput", which does not exist');

        (new ActionCompilerPass())->process($container);
    }

    public function testRejectsAnInputWithConstructorArguments(): void
    {
        $container = new ContainerBuilder();
        $this->registerRuleAndCostSource($container);
        $container->register(CtorInputAction::class, CtorInputAction::class);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('which needs constructor arguments. A display fills it with defaults only');

        (new ActionCompilerPass())->process($container);
    }

    public function testRejectsAFormThatIsNoFormType(): void
    {
        $container = new ContainerBuilder();
        $this->registerRuleAndCostSource($container);
        $container->register(BadFormAction::class, BadFormAction::class);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('cites the form "DateTime", which is no FormType');

        (new ActionCompilerPass())->process($container);
    }

    public function testRejectsAnEmptyIcon(): void
    {
        $container = new ContainerBuilder();
        $this->registerRuleAndCostSource($container);
        $container->register(NoIconAction::class, NoIconAction::class);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('names no icon');

        (new ActionCompilerPass())->process($container);
    }

    public function testRejectsAnUnknownCostSource(): void
    {
        $container = new ContainerBuilder();
        $this->registerRuleAndCostSource($container);
        $container->register(BadCostAction::class, BadCostAction::class);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('cites the cost source "nowhere", which no service carries');

        (new ActionCompilerPass())->process($container);
    }

    public function testRejectsAnUnknownRule(): void
    {
        $container = new ContainerBuilder();
        $this->registerRuleAndCostSource($container);
        $container->register(BadRuleAction::class, BadRuleAction::class);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('cites the rule "nowhere", which no service carries');

        (new ActionCompilerPass())->process($container);
    }

    public function testRejectsASecondAttributeOnOneClass(): void
    {
        $container = new ContainerBuilder();
        $this->registerRuleAndCostSource($container);
        $container->register(TwiceDeclaredAction::class, TwiceDeclaredAction::class);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('declares more than one Action attribute');

        (new ActionCompilerPass())->process($container);
    }

    public function testRejectsARuleWithoutAnId(): void
    {
        $container = new ContainerBuilder();
        $container->register(AlwaysPassesRule::class, AlwaysPassesRule::class)
            ->addTag('app.action_rule');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('carries the tag "app.action_rule" without an id attribute');

        (new ActionCompilerPass())->process($container);
    }

    public function testRejectsADuplicateRuleId(): void
    {
        $container = new ContainerBuilder();
        $container->register(AlwaysPassesRule::class, AlwaysPassesRule::class)
            ->addTag('app.action_rule', ['id' => 'always-passes']);
        $container->register(OtherRule::class, OtherRule::class)
            ->addTag('app.action_rule', ['id' => 'always-passes']);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('register the same app.action_rule id "always-passes"');

        (new ActionCompilerPass())->process($container);
    }

    private function registerRuleAndCostSource(ContainerBuilder $container): void
    {
        $container->register(AlwaysPassesRule::class, AlwaysPassesRule::class)
            ->addTag('app.action_rule', ['id' => 'always-passes']);
        $container->register(PointsCostSource::class, PointsCostSource::class)
            ->addTag('app.action_cost', ['id' => 'points']);
    }
}

final class SurveyInput
{
    public string $note = '';
}

final class CtorInput
{
    public function __construct(
        public readonly string $note,
    ) {
    }
}

/**
 * @extends AbstractType<SurveyInput>
 */
final class SurveyFormType extends AbstractType
{
}

#[Action(slug: 'demo.valid', input: SurveyInput::class, form: SurveyFormType::class, icon: 'bi:check', costSource: 'points', callback: true, rules: ['always-passes'])]
#[Reference(slug: 'demo.valid', title: 'Valid', summary: 'The declaration every check accepts.')]
final class ValidAction implements ActionContract
{
    public function evaluate(ActionContext $context): ?Refusal
    {
        return null;
    }

    public function cost(ActionContext $context, object $input): int
    {
        return 1;
    }

    public function preview(ActionContext $context, object $input): string
    {
        return 'Valid.';
    }

    public function execute(ActionContext $context, object $input): string
    {
        return 'Valid.';
    }
}

#[Action(slug: 'demo.valid', input: SurveyInput::class, form: SurveyFormType::class, icon: 'bi:check')]
#[Reference(slug: 'demo.valid', title: 'Duplicate', summary: 'The same slug twice.')]
final class DuplicateAction implements ActionContract
{
    public function evaluate(ActionContext $context): ?Refusal
    {
        return null;
    }

    public function cost(ActionContext $context, object $input): int
    {
        return 1;
    }

    public function preview(ActionContext $context, object $input): string
    {
        return 'Duplicate.';
    }

    public function execute(ActionContext $context, object $input): string
    {
        return 'Duplicate.';
    }
}

#[Action(slug: 'Bad Slug', input: SurveyInput::class, form: SurveyFormType::class, icon: 'bi:check')]
#[Reference(slug: 'Bad Slug', title: 'Bad slug', summary: 'A slug outside the rule.')]
final class BadSlugAction implements ActionContract
{
    use ActionBody;
}

#[Action(slug: 'bad-role', input: SurveyInput::class, form: SurveyFormType::class, role: 'role_user', icon: 'bi:check')]
#[Reference(slug: 'bad-role', title: 'Bad role', summary: 'A role outside the rule.')]
final class BadRoleAction implements ActionContract
{
    use ActionBody;
}

#[Action(slug: 'no-contract', input: SurveyInput::class, form: SurveyFormType::class, icon: 'bi:check')]
#[Reference(slug: 'no-contract', title: 'No contract', summary: 'A service that implements nothing.')]
final class NoContractAction
{
}

#[Action(slug: 'no-reference', input: SurveyInput::class, form: SurveyFormType::class, icon: 'bi:check')]
final class NoReferenceAction implements ActionContract
{
    use ActionBody;
}

#[Action(slug: 'bad-subject', input: SurveyInput::class, form: SurveyFormType::class, subject: \DateTime::class, icon: 'bi:check')]
#[Reference(slug: 'bad-subject', title: 'Bad subject', summary: 'A subject that is no entity.')]
final class BadSubjectAction implements ActionContract
{
    use ActionBody;
}

#[Action(slug: 'unknown-subject', input: SurveyInput::class, form: SurveyFormType::class, subject: 'App\NoSuchSubject', icon: 'bi:check')]
#[Reference(slug: 'unknown-subject', title: 'Unknown subject', summary: 'A subject class that does not exist.')]
final class UnknownSubjectAction implements ActionContract
{
    use ActionBody;
}

#[Action(slug: 'unknown-input', input: 'App\NoSuchInput', form: SurveyFormType::class, icon: 'bi:check')]
#[Reference(slug: 'unknown-input', title: 'Unknown input', summary: 'An input class that does not exist.')]
final class UnknownInputAction implements ActionContract
{
    use ActionBody;
}

#[Action(slug: 'ctor-input', input: CtorInput::class, form: SurveyFormType::class, icon: 'bi:check')]
#[Reference(slug: 'ctor-input', title: 'Constructor input', summary: 'An input class that needs arguments.')]
final class CtorInputAction implements ActionContract
{
    use ActionBody;
}

#[Action(slug: 'bad-form', input: SurveyInput::class, form: \DateTime::class, icon: 'bi:check')]
#[Reference(slug: 'bad-form', title: 'Bad form', summary: 'A form that is no FormType.')]
final class BadFormAction implements ActionContract
{
    use ActionBody;
}

#[Action(slug: 'no-icon', input: SurveyInput::class, form: SurveyFormType::class)]
#[Reference(slug: 'no-icon', title: 'No icon', summary: 'A declaration without an icon.')]
final class NoIconAction implements ActionContract
{
    use ActionBody;
}

#[Action(slug: 'bad-cost', input: SurveyInput::class, form: SurveyFormType::class, icon: 'bi:check', costSource: 'nowhere')]
#[Reference(slug: 'bad-cost', title: 'Bad cost', summary: 'A cost source no service carries.')]
final class BadCostAction implements ActionContract
{
    use ActionBody;
}

#[Action(slug: 'bad-rule', input: SurveyInput::class, form: SurveyFormType::class, icon: 'bi:check', rules: ['nowhere'])]
#[Reference(slug: 'bad-rule', title: 'Bad rule', summary: 'A rule no service carries.')]
final class BadRuleAction implements ActionContract
{
    use ActionBody;
}

#[Action(slug: 'twice', input: SurveyInput::class, form: SurveyFormType::class, icon: 'bi:check')]
#[Action(slug: 'twice-again', input: SurveyInput::class, form: SurveyFormType::class, icon: 'bi:check')]
#[Reference(slug: 'twice', title: 'Twice', summary: 'Two Action attributes on one class.')]
final class TwiceDeclaredAction implements ActionContract
{
    use ActionBody;
}

final class AlwaysPassesRule implements ActionRuleInterface
{
    public function evaluate(ActionContext $context): ?Refusal
    {
        return null;
    }
}

final class OtherRule implements ActionRuleInterface
{
    public function evaluate(ActionContext $context): ?Refusal
    {
        return null;
    }
}

final class PointsCostSource implements CostSourceInterface
{
    public function unit(): string
    {
        return 'actions.unit.points';
    }

    public function refuseWhenUnpayable(User $user, int $amount): ?Refusal
    {
        return null;
    }

    public function balance(User $user): int
    {
        return $user->getPoints();
    }

    public function charge(User $user, int $amount): void
    {
    }

    public function refund(User $user, int $amount): void
    {
    }
}

trait ActionBody
{
    public function evaluate(ActionContext $context): ?Refusal
    {
        return null;
    }

    public function cost(ActionContext $context, object $input): int
    {
        return 1;
    }

    public function preview(ActionContext $context, object $input): string
    {
        return 'Body.';
    }

    public function execute(ActionContext $context, object $input): string
    {
        return 'Body.';
    }
}
