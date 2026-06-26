<?php

declare(strict_types=1);

namespace Attlaz\Adapter\Base\Model\Ssh;

/**
 * Result of an SSH command: its aggregated output plus the exit status.
 *
 * Exit status is only known once the command's channel closes, so it can never be streamed;
 * it always belongs to this completed-command result. Live output, if needed, is delivered
 * separately via the execute() output callback while the command is still running.
 */
final class SSHCommandResult implements \Stringable
{
    public function __construct(
        public readonly string   $output,
        /** Exit status, or null when unavailable (e.g. PTY mode). */
        public readonly int|null $exitStatus,
    )
    {
    }

    /** True when the command reported a zero exit status. */
    public function successful(): bool
    {
        return $this->exitStatus === 0;
    }

    public function __toString(): string
    {
        return $this->output;
    }
}
