<?php

namespace App\Action;

use App\Entity\User;

/**
 * One cost source, the wallet an action charges. Cost sources register
 * through the app.action_cost tag, which carries the id in its
 * attributes. The starter ships one demo implementation; a derived
 * application registers its own economy under its own id.
 */
interface CostSourceInterface
{
    /**
     * The unit shown next to an amount, a key of the actions domain
     * that takes the amount as the %count% parameter.
     */
    public function unit(): string;

    /**
     * Null when the user can pay the amount, the refusal otherwise.
     */
    public function refuseWhenUnpayable(User $user, int $amount): ?Refusal;

    /**
     * The balance shown in the popup, or null when the source shows no
     * balance.
     */
    public function balance(User $user): ?int;

    public function charge(User $user, int $amount): void;

    public function refund(User $user, int $amount): void;
}
