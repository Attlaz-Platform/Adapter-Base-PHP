<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base\Model\Error;

class InvalidAdapterConnectionConfigurationException extends \Exception
{
    public function __construct(
        string          $message,
        public string   $connectionId,
        public string   $configurationId,
                        $code = 0,
        \Throwable|null $previous = null
    )
    {
        parent::__construct($message, $code, $previous);
    }

}
