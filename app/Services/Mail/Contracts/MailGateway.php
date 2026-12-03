<?php

namespace App\Services\Mail\Contracts;

use App\Services\Mail\Data\OutgoingEmail;
use App\Services\Mail\Exceptions\MailDeliveryException;

interface MailGateway
{
    /**
     * Deliver one email (to at most one chunk of recipients) and return the provider's message id, if it gave one.
     *
     * @throws MailDeliveryException
     */
    public function send(OutgoingEmail $email): ?string;
}
