<?php

namespace Violinist\UpdateCheckRunner\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Violinist\ProjectData\ProjectData;
use Violinist\UpdateCheckRunner\MissingEnvironmentVariableException;
use Violinist\UpdateCheckRunner\RunnerConfig;

class RunnerConfigTest extends TestCase
{
    public function testDefaults()
    {
        $config = RunnerConfig::fromEnv([
            'REPO_TOKEN' => 'token',
            'PROJECT_URL' => 'https://github.com/user/repo',
        ]);
        self::assertEquals('token', $config->getRepoToken());
        self::assertEquals('https://github.com/user/repo', $config->getProjectUrl());
        self::assertEquals([], $config->getTokens());
        self::assertNull($config->getProject());
        self::assertNull($config->getLicenceKey());
        self::assertEquals('', $config->getForkTo());
        self::assertEquals('', $config->getTokenUrl());
        self::assertEquals('', $config->getHostname());
    }

    public function testAllValues()
    {
        $project = new ProjectData();
        $project->setNid(123);
        $config = RunnerConfig::fromEnv([
            'REPO_TOKEN' => 'token',
            'PROJECT_URL' => 'https://github.com/user/repo',
            'TOKENS' => json_encode(['github.com' => 'other-token']),
            'PROJECT_DATA' => json_encode(serialize($project)),
            'LICENCE_KEY' => 'licence',
            'fork_to' => 'fork-user',
            'token_url' => 'https://example.com/token',
            'violinist_hostname' => 'host',
        ]);
        self::assertEquals(['github.com' => 'other-token'], $config->getTokens());
        self::assertInstanceOf(ProjectData::class, $config->getProject());
        self::assertEquals(123, $config->getProject()->getNid());
        self::assertEquals('licence', $config->getLicenceKey());
        self::assertEquals('fork-user', $config->getForkTo());
        self::assertEquals('https://example.com/token', $config->getTokenUrl());
        self::assertEquals('host', $config->getHostname());
    }

    /**
     * @dataProvider legacyProvider
     */
    public function testLegacyVariablesOverride(string $legacy, string $new)
    {
        $env = [
            'REPO_TOKEN' => 'token',
            'PROJECT_URL' => 'https://github.com/user/repo',
            $legacy => 'legacy-value',
        ];
        $config = RunnerConfig::fromEnv($env);
        $getter = $new === 'REPO_TOKEN' ? 'getRepoToken' : 'getProjectUrl';
        self::assertEquals('legacy-value', $config->$getter());
    }

    public function legacyProvider() : array
    {
        return [
            ['user_token', 'REPO_TOKEN'],
            ['USER_TOKEN', 'REPO_TOKEN'],
            ['project_url', 'PROJECT_URL'],
            ['REPO_URL', 'PROJECT_URL'],
        ];
    }

    public function testLegacyOnlyIsEnough()
    {
        $config = RunnerConfig::fromEnv([
            'user_token' => 'token',
            'project_url' => 'https://github.com/user/repo',
        ]);
        self::assertEquals('token', $config->getRepoToken());
        self::assertEquals('https://github.com/user/repo', $config->getProjectUrl());
    }

    /**
     * @dataProvider missingProvider
     */
    public function testMissingRequired(array $env, string $missing)
    {
        try {
            RunnerConfig::fromEnv($env);
            self::fail('Expected an exception');
        } catch (MissingEnvironmentVariableException $e) {
            self::assertEquals($missing, $e->getVariable());
            self::assertEquals('Missing required environment variable ' . $missing, $e->getMessage());
        }
    }

    public function missingProvider() : array
    {
        return [
            [[], 'REPO_TOKEN'],
            [['PROJECT_URL' => 'https://github.com/user/repo'], 'REPO_TOKEN'],
            [['REPO_TOKEN' => 'token'], 'PROJECT_URL'],
            [['REPO_TOKEN' => '', 'PROJECT_URL' => 'https://github.com/user/repo'], 'REPO_TOKEN'],
        ];
    }

    public function testInvalidTokensAndProjectData()
    {
        $config = RunnerConfig::fromEnv([
            'REPO_TOKEN' => 'token',
            'PROJECT_URL' => 'https://github.com/user/repo',
            'TOKENS' => 'not json',
            'PROJECT_DATA' => 'not json either',
        ]);
        self::assertEquals([], $config->getTokens());
        self::assertNull($config->getProject());
    }
}
