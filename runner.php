<?php

/**
 * @file
 * Runner.
 *
 * @author eiriksm <eirik@morland.no>
 */

use eiriksm\CosyComposer\CommandExecuter;
use eiriksm\CosyComposer\CosyComposer;
use eiriksm\CosyComposer\Message;
use eiriksm\CosyComposer\ProcessFactory;
use eiriksm\GitInfo\GitInfo;
use Symfony\Component\Dotenv\Dotenv;
use violinist\LicenceCheck\Licence;
use violinist\LicenceCheck\LicenceChecker;
use Violinist\UpdateCheckRunner\MissingEnvironmentVariableException;
use Violinist\UpdateCheckRunner\RunnerConfig;
use Wa72\SimpleLogger\ArrayLogger;

require_once "vendor/autoload.php";

/**
 * Prints the messages as JSON and exits.
 *
 * @return never
 */
function create_output_and_exit($output, $code)
{
    $json = [];
    foreach ($output as $message) {
        if (empty($message)) {
            continue;
        }
        $json[] = [
            'message' => $message->getMessage(),
            'context' => $message->getContext(),
            'timestamp' => $message->getTimestamp(),
            'type' => $message->getType(),
        ];
    }
    print json_encode($json);
    exit($code);
}

try {
    $config = RunnerConfig::fromEnv($_SERVER);
} catch (MissingEnvironmentVariableException $e) {
    create_output_and_exit([new Message($e->getMessage(), Message::ERROR)], 1);
}
$url = $config->getProjectUrl();

$valid_public_keys = [
    // Production key for violinist.io.
    '7f21f9fdf700d388dda33e1463b541c7ccbdcbf9e35a120fbfbf97c0dccc2385',
    // CI key for violinist.io.
    '8e342a2dd1229474e5b3e0a9553e0af239acf42eabf5cf12c8bdb5dc864fbe7e',
];

$pre_run_messages = [];
$allow_assignees = false;

if ($licence_key = $config->getLicenceKey()) {
    $pre_run_messages[] = new Message('Licence key found in environment. Checking validity.', Message::COMMAND);
    $has_valid_key = false;
    foreach ($valid_public_keys as $valid_public_key) {
        $checked = LicenceChecker::createFromLicenceAndKey($licence_key, $valid_public_key);
        if ($checked->isValid()) {
            $has_valid_key = true;
            $pre_run_messages[] = new Message('Licence key is valid for public key ' . $valid_public_key, Message::COMMAND);
            break;
        }
    }
    if (!$has_valid_key) {
        $pre_run_messages[] = new Message('Licence key is not valid for any of the known public keys.', Message::COMMAND);
        $pre_run_messages[] = new Message('Licence key: ' . $licence_key, Message::COMMAND);
        create_output_and_exit($pre_run_messages, 1);
    } else {
        // Check if the licence is valid for the repository.
        $licence = $checked->getPayload();
        if (!$licence->isValidForRepository($url)) {
            $pre_run_messages[] = new Message('Licence key is not valid for the repository ' . $url . '. The required URL prefix is ' . $licence->getData()[Licence::PREFIX_DATA_KEY], Message::COMMAND);
            create_output_and_exit($pre_run_messages, 1);
        }
        $pre_run_messages[] = new Message('Licence key expiry: ' . date('c', $checked->getPayload()->getExpiry()), Message::COMMAND);
        $expiry = $checked->getPayload()->getExpiry();
        if ($expiry < time()) {
            $pre_run_messages[] = new Message('Licence key has expired.', Message::ERROR);
            create_output_and_exit($pre_run_messages, 1);
        }
        $one_month_from_now = time() + (30 * 24 * 60 * 60);
        if ($expiry < $one_month_from_now) {
            $pre_run_messages[] = new Message('WARNING: Licence key expires in less than 30 days.');
        }
        $data = $checked->getPayload()->getData();
        $pre_run_messages[] = new Message('Licence key data: ' . json_encode($data), Message::COMMAND);
        if (empty($data['is_saas'])) {
            // This means the licence is not for the SaaS version, which means
            // its for the self hosted version. Which means we should allow the
            // assignees.
            $allow_assignees = true;
        }
    }
} else {
    // Print exactly one message in the same format as we would have, had we run an actual update run.
    $messages = [];
    $messages[] = new Message('No licence key found in environment. Aborting update job');
    create_output_and_exit($messages, 1);
}

$logger = new ArrayLogger();
$cosy = new CosyComposer(new CommandExecuter($logger, new ProcessFactory()));
$cosy->setLogger($logger);
$cosy->setUrl($url);
$cosy->setViolinistHostname($config->getHostname());
$cosy->setAuthentication($config->getRepoToken());
$cosy->setUserToken($config->getRepoToken());
$cosy->setForkUser($config->getForkTo());
if ($project = $config->getProject()) {
    $cosy->setProject($project);
}
$cosy->setAssigneesAllowed($allow_assignees);
$cosy->setTokenUrl($config->getTokenUrl());
$cosy->setTokens($config->getTokens());
$cosy
    ->setTmpDir(
        sprintf(
            '/tmp/violinist-%d-%s-%s',
            8,
            date('Y.m.d-H.i.s', time()),
            uniqid()
        )
    );
$git = new GitInfo();
if ($hash = $git->getShortHash()) {
    $_SERVER['queue_runner_revision'] = $hash;
} else {
    $file = __DIR__ . '/VERSION';
    if (file_exists($file)) {
        $_SERVER['queue_runner_revision'] = trim(file_get_contents($file));
    }
}

// This is useful for overriding env vars in local development.
try {
    $env = new Dotenv();
    $env->load(__DIR__ . '/.env');
} catch (Throwable $e) {
    // We tried.
}

// Make sure USE_CLOSE_NO_LONGER_RELEVANT is available via getenv(), since the
// library checks it with getenv() but it may only be set in $_SERVER.
if (!empty($_SERVER['USE_CLOSE_NO_LONGER_RELEVANT'])) {
    putenv('USE_CLOSE_NO_LONGER_RELEVANT=' . $_SERVER['USE_CLOSE_NO_LONGER_RELEVANT']);
}

// Keep track of what status code we should exit with.
$code = 0;
try {
    $cosy->run();
    $output = $cosy->getOutput();
} catch (Exception $e) {
    $output = $cosy->getOutput();
    $output[] = new Message('Caught Exception: ' . $e->getMessage() . ' with the stack trace ' . $e->getTraceAsString(), Message::ERROR);
    $code = 1;
}

// Prepend the pre-run messages we have stored.
$output = array_merge($pre_run_messages, $output);
create_output_and_exit($output, $code);
