<?php

namespace App\Domain\DryCleaning\Exceptions;

use DomainException;

/**
 * A portal change to a `DryCleanPortalRequest` row that the field ownership forbids (DryCleanRequestFields): the till's
 * answer members, an answer status, a request the till has already answered (or that was cancelled), a change to the
 * request itself after it was sent, or a request moved to another shop.
 */
final class DryCleanRequestRefused extends DomainException {}
