<?php

namespace App\Domain\Mail\Data;

final readonly class AgreementRequestData
{
    public function __construct(
        public string $businessName,
        public string $recipientName,
        /** The signing link (holds the agreement's token). */
        public string $url,
        /** 0 = the first email; 1, 2… = which reminder. */
        public int $reminder = 0,
        public ?string $companyId = null,
    ) {}
}
