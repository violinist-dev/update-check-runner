<?php

namespace Violinist\UpdateCheckRunner;

use Violinist\ProjectData\ProjectData;

/**
 * The runner's settings, read from the environment.
 */
class RunnerConfig
{
    /**
     * Legacy variable names, and the variables they map to.
     *
     * A legacy variable overrides the new one when both are set.
     */
    public const LEGACY_VARIABLES = [
        'user_token' => 'REPO_TOKEN',
        'project_url' => 'PROJECT_URL',
        'tokens' => 'TOKENS',
        'project' => 'PROJECT_DATA',
        // These ones are considered aliases.
        'USER_TOKEN' => 'REPO_TOKEN',
        'REPO_URL' => 'PROJECT_URL',
    ];

    public const REQUIRED_VARIABLES = [
        'REPO_TOKEN',
        'PROJECT_URL',
    ];

    /**
     * @var string
     */
    private $repoToken;

    /**
     * @var string
     */
    private $projectUrl;

    /**
     * @var array
     */
    private $tokens;

    /**
     * @var ProjectData|null
     */
    private $project;

    /**
     * @var string|null
     */
    private $licenceKey;

    /**
     * @var string
     */
    private $forkTo;

    /**
     * @var string
     */
    private $tokenUrl;

    /**
     * @var string
     */
    private $hostname;

    private function __construct()
    {
    }

    /**
     * Creates the config from environment variables, such as $_SERVER.
     *
     * @throws MissingEnvironmentVariableException
     *   When a required variable is empty or not set.
     */
    public static function fromEnv(array $env) : self
    {
        foreach (self::LEGACY_VARIABLES as $old => $new) {
            if (!empty($env[$old])) {
                $env[$new] = $env[$old];
            }
        }
        foreach (self::REQUIRED_VARIABLES as $required) {
            if (empty($env[$required])) {
                throw new MissingEnvironmentVariableException($required);
            }
        }

        $config = new self();
        $config->repoToken = $env['REPO_TOKEN'];
        $config->projectUrl = $env['PROJECT_URL'];

        $tokens = !empty($env['TOKENS']) ? @json_decode($env['TOKENS'], true) : [];
        $config->tokens = is_array($tokens) ? $tokens : [];

        $project = !empty($env['PROJECT_DATA']) ? @unserialize(@json_decode($env['PROJECT_DATA'])) : null;
        $config->project = $project instanceof ProjectData ? $project : null;

        $config->licenceKey = !empty($env['LICENCE_KEY']) ? $env['LICENCE_KEY'] : null;

        // These are only used by the SaaS version, for public GitHub repos
        // with a token that has no repo scope. They have no effect when
        // self-hosting.
        $config->forkTo = !empty($env['fork_to']) ? $env['fork_to'] : '';
        $config->tokenUrl = !empty($env['token_url']) ? $env['token_url'] : '';

        $config->hostname = !empty($env['violinist_hostname']) ? $env['violinist_hostname'] : '';

        return $config;
    }

    public function getRepoToken() : string
    {
        return $this->repoToken;
    }

    public function getProjectUrl() : string
    {
        return $this->projectUrl;
    }

    public function getTokens() : array
    {
        return $this->tokens;
    }

    public function getProject() : ?ProjectData
    {
        return $this->project;
    }

    public function getLicenceKey() : ?string
    {
        return $this->licenceKey;
    }

    public function getForkTo() : string
    {
        return $this->forkTo;
    }

    public function getTokenUrl() : string
    {
        return $this->tokenUrl;
    }

    public function getHostname() : string
    {
        return $this->hostname;
    }
}
