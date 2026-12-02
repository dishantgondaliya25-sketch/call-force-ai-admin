<?php

namespace App\Services\Payment;

use RuntimeException;

class InvalidWebhookSignatureException extends RuntimeException
{
}
