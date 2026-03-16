<?php

namespace Klsoft\Yii3CacheDoctrine;

use RuntimeException;
use Psr\SimpleCache\InvalidArgumentException as PsrInvalidArgumentException;

final class InvalidArgumentException extends RuntimeException implements PsrInvalidArgumentException
{
}

