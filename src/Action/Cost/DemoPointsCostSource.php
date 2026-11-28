<?php

namespace App\Action\Cost;

use App\Action\CostSourceInterface;
use App\Action\Refusal;
use App\Entity\User;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * The example cost source of the starter: a points balance on the user
 * account. Every new account starts with the default balance the
 * column carries. A derived application registers its own cost source
 * and its own balance instead.
 */
#[AutoconfigureTag('app.action_cost', attributes: ['id' => 'demo-points'])]
final class DemoPointsCostSource implements CostSourceInterface
{
    public function unit(): string
    {
        return 'actions.unit.points';
    }

    public function refuseWhenUnpayable(User $user, int $amount): ?Refusal
    {
        if ($user->getPoints() < $amount) {
            return new Refusal('actions.cost.insufficient', ['%cost%' => $amount]);
        }

        return null;
    }

    public function balance(User $user): int
    {
        return $user->getPoints();
    }

    public function charge(User $user, int $amount): void
    {
        $user->adjustPoints(-$amount);
    }

    public function refund(User $user, int $amount): void
    {
        $user->adjustPoints($amount);
    }
}
