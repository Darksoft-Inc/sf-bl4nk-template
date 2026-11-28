<?php

namespace App\Entity;

use App\Repository\ActionRunRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * One recorded attempt or run of an action: who, when, the action, the
 * subject row, the submitted input, the charged cost, and the result
 * text. A refused attempt records nothing; a recursion attempt records
 * a run with its refusal as the result.
 */
#[ORM\Entity(repositoryClass: ActionRunRepository::class)]
#[ORM\Table(name: 'action_run')]
#[ORM\Index(columns: ['ran_at'], name: 'idx_action_run_ran_at')]
class ActionRun
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /**
     * The slug of the action that ran.
     */
    #[ORM\Column(length: 64)]
    private string $action;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $user = null;

    /**
     * The row id of the subject the action ran against, or null for a
     * global action. The action slug names the class, so no class column
     * exists.
     */
    #[ORM\Column(nullable: true)]
    private ?int $subjectId = null;

    /**
     * The submitted input as JSON.
     */
    #[ORM\Column(type: 'text')]
    private string $input;

    /**
     * The amount the cost source charged for the run.
     */
    #[ORM\Column]
    private int $cost = 0;

    #[ORM\Column(length: 255)]
    private string $result;

    #[ORM\Column]
    private \DateTimeImmutable $ranAt;

    /**
     * When the callback processed this run, set by the callback listener.
     */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $callbackProcessedAt = null;

    public function __construct(
        string $action,
        ?User $user,
        ?int $subjectId,
        string $input,
        int $cost,
        string $result,
        \DateTimeImmutable $ranAt,
    ) {
        $this->action = $action;
        $this->user = $user;
        $this->subjectId = $subjectId;
        $this->input = $input;
        $this->cost = $cost;
        $this->result = $result;
        $this->ranAt = $ranAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getAction(): string
    {
        return $this->action;
    }

    public function getUser(): ?User
    {
        return $this->user;
    }

    public function getSubjectId(): ?int
    {
        return $this->subjectId;
    }

    public function getInput(): string
    {
        return $this->input;
    }

    public function getCost(): int
    {
        return $this->cost;
    }

    public function getResult(): string
    {
        return $this->result;
    }

    public function getRanAt(): \DateTimeImmutable
    {
        return $this->ranAt;
    }

    public function getCallbackProcessedAt(): ?\DateTimeImmutable
    {
        return $this->callbackProcessedAt;
    }

    public function markCallbackProcessed(\DateTimeImmutable $at): void
    {
        $this->callbackProcessedAt = $at;
    }
}
