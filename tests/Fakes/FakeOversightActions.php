<?php

namespace Tests\Fakes;

/** Records each fix it is asked for and answers with a plain message, like OversightActions will. */
class FakeOversightActions
{
    /** @var array<int, array{0: string, 1: array}> */
    public array $calls = [];

    /** Throw this from the next call, to test refusals. */
    public ?\Throwable $throw = null;

    private function record(string $method, array $args): void
    {
        $this->calls[] = [$method, $args];

        if ($this->throw) {
            [$e, $this->throw] = [$this->throw, null];
            throw $e;
        }
    }

    public function assignGroupLeader(int $groupId, int $leaderId): string
    {
        $this->record(__FUNCTION__, func_get_args());

        return 'Leader assigned.';
    }

    public function sendLoginLink(int $leaderId): string
    {
        $this->record(__FUNCTION__, func_get_args());

        return 'Login link sent.';
    }

    public function updateSchedule(int $groupId, array $schedule): string
    {
        $this->record(__FUNCTION__, func_get_args());

        return 'Schedule saved.';
    }

    public function updateMemberContact(int $memberId, ?string $phone, ?string $email): string
    {
        $this->record(__FUNCTION__, func_get_args());

        return 'Contact details saved.';
    }

    public function remindNotSent(array $groupIds): int
    {
        $this->record(__FUNCTION__, func_get_args());

        return count($groupIds);
    }
}
