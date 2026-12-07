<?php

namespace Violinist\UpdateCheckRunner;

class MissingEnvironmentVariableException extends \RuntimeException
{
    /**
     * @var string
     */
    private $variable;

    public function __construct(string $variable)
    {
        $this->variable = $variable;
        parent::__construct('Missing required environment variable ' . $variable);
    }

    public function getVariable() : string
    {
        return $this->variable;
    }
}
