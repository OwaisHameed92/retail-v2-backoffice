<?php

namespace App\Domain\Mail\Data;

use Carbon\CarbonInterface;

final readonly class AgreementSignedData
{
    public function __construct(
        public string $businessName,
        public string $recipientName,
        public string $signedName,
        public CarbonInterface $signedAt,
        /** The agreement id: its PDF is rendered in the queue worker. */
        public string $agreementId,
        /** Our own copy (staff), worded for us. */
        public bool $staffCopy = false,
        public ?string $companyId = null,
    ) {}
}
