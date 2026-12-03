<?php

namespace App\Services\Mail\Data;

/**
 * Decides which queue an email waits in. Workers should be started with the queues in this order
 * (`--queue=mail-high,mail,default`) so a one-time code never waits behind a large bulk send.
 */
enum MailPriority: string
{
    case Transactional = 'transactional';
    case Bulk = 'bulk';

    public function queue(): string
    {
        return match ($this) {
            self::Transactional => 'mail-high',
            self::Bulk => 'mail',
        };
    }
}
