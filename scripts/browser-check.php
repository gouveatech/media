<?php
declare(strict_types=1);

use GouveaTech\Media\MediaChoice;
use GouveaTech\Media\MediaPicker;
use GouveaTech\Ui\Ui;

require dirname(__DIR__) . '/vendor/autoload.php';

$chrome = getenv('CHROME_BIN') ?: '';
$candidates = array_filter([
    $chrome,
    PHP_OS_FAMILY === 'Windows' ? 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe' : '/usr/bin/google-chrome',
    PHP_OS_FAMILY === 'Windows' ? 'C:\\Program Files (x86)\\Google\\Chrome\\Application\\chrome.exe' : '/usr/bin/chromium',
    PHP_OS_FAMILY === 'Windows' ? null : '/usr/bin/chromium-browser',
]);
$chrome = '';
foreach ($candidates as $candidate) {
    if (is_file($candidate)) {
        $chrome = $candidate;
        break;
    }
}
if ($chrome === '') {
    throw new RuntimeException('Chrome was not found. Set CHROME_BIN to a real Chrome or Chromium executable.');
}

$directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gt-media-browser-' . bin2hex(random_bytes(8));
if (!mkdir($directory, 0700)) {
    throw new RuntimeException('The temporary browser fixture could not be created.');
}
$ui = new Ui();
$picker = (new MediaPicker())->render('asset', 'Choose a preview', [
    new MediaChoice('one', 'A media item with a deliberately long label to test wrapping at narrow widths', 'preview.svg', 'Synthetic preview'),
    new MediaChoice('two', 'Second item', 'preview.svg', 'Synthetic preview'),
], $ui->scope(idPrefix: 'media'), 'one')->toString();
// A second picker on the same page must keep unique ids and an independent radio group.
$secondPicker = (new MediaPicker())->render('cover', 'Choose a cover', [
    new MediaChoice('cover-1', 'Cover <b>one</b>', 'preview.svg', ''),
], $ui->scope(idPrefix: 'cover'))->toString();
$html = '<!doctype html><html lang="en" data-gt-theme="light"><head><meta charset="utf-8">'
    . '<meta http-equiv="Content-Security-Policy" content="default-src \'none\'; style-src \'self\'; script-src \'self\'; img-src \'self\'; base-uri \'none\'; form-action \'self\'">'
    . '<meta name="viewport" content="width=device-width, initial-scale=1">'
    . '<link rel="stylesheet" href="design-system.css"><link rel="stylesheet" href="media-picker.css">'
    . '<link rel="stylesheet" href="page.css"><script src="browser-check.js" defer></script>'
    . '</head><body><main><form action="/submit" method="get">' . $picker . $secondPicker
    . '<button type="submit">Choose</button></form></main></body></html>';
$darkHtml = str_replace('data-gt-theme="light"', 'data-gt-theme="dark"', $html);
$noJavascriptHtml = str_replace(
    ["script-src \'self\';", '<script src="browser-check.js" defer></script>'],
    ["script-src \'none\';", ''],
    $html,
);
$script = <<<'JS'
document.addEventListener('DOMContentLoaded', () => {
  const form = document.querySelector('form');
  form?.addEventListener('submit', event => {
    event.preventDefault();
    document.documentElement.dataset.submitted = new URLSearchParams(new FormData(form)).toString();
  });
  const root = document.querySelector('.gt-media-picker');
  const input = root?.querySelector('input[type="radio"]');
  const label = input ? document.querySelector(`label[for="${CSS.escape(input.id)}"]`) : null;
  const style = input ? getComputedStyle(input.closest('label')) : null;
  const rgb = value => value.match(/[\d.]+/g).slice(0, 3).map(Number);
  const luminance = color => {
    const channels = rgb(color).map(channel => channel / 255).map(channel => channel <= 0.04045 ? channel / 12.92 : ((channel + 0.055) / 1.055) ** 2.4);
    return channels[0] * 0.2126 + channels[1] * 0.7152 + channels[2] * 0.0722;
  };
  const contrastOf = (color, backgroundColor) => {
    const foreground = luminance(color);
    const background = luminance(backgroundColor);
    return (Math.max(foreground, background) + 0.05) / (Math.min(foreground, background) + 0.05);
  };
  const legend = root?.querySelector('legend');
  const pageBackground = getComputedStyle(document.body).backgroundColor;
  const ids = [...document.querySelectorAll('[id]')].map(element => element.id);
  const pickers = [...document.querySelectorAll('.gt-media-picker')];
  document.documentElement.dataset.browserResult = JSON.stringify({
    innerWidth: window.innerWidth,
    scrollWidth: document.documentElement.scrollWidth,
    labelled: Boolean(input && label && label.control === input),
    keyboardFocusable: Boolean(input && input.tabIndex >= 0),
    contrast: style ? contrastOf(style.color, style.backgroundColor) : 0,
    legendPageContrast: legend ? contrastOf(getComputedStyle(legend).color, pageBackground) : 0,
    legendFieldsetContrast: legend ? contrastOf(getComputedStyle(legend).color, getComputedStyle(root).backgroundColor) : 0,
    darkPage: luminance(pageBackground) < 0.05,
    pickers: pickers.length,
    uniqueIds: ids.length > 0 && new Set(ids).size === ids.length,
    independentGroups: pickers.length === 2 && pickers[0].querySelector('input').name !== pickers[1].querySelector('input').name,
    escapedLabel: pickers[1]?.querySelector('.gt-media-picker__label')?.textContent === 'Cover <b>one</b>',
    form: Boolean(root?.closest('form') && root.closest('form')?.querySelector('button[type="submit"]'))
  });
});
JS;
$svg = '<svg xmlns="http://www.w3.org/2000/svg" width="32" height="24"><rect width="32" height="24" fill="#356699"/></svg>';
$css = file_get_contents(dirname(__DIR__) . '/resources/media-picker.css');
$designSystem = file_get_contents(dirname(__DIR__) . '/vendor/gouveatech/design-system/dist/gouveatech-design-system.css');
if (!is_string($css) || !is_string($designSystem)) {
    throw new RuntimeException('The MediaPicker or Design System stylesheet fixture could not be read.');
}
foreach ([
    'index.html' => $html,
    'index-dark.html' => $darkHtml,
    'index-nojs.html' => $noJavascriptHtml,
    'browser-check.js' => $script,
    'media-picker.css' => $css,
    'design-system.css' => $designSystem,
    'page.css' => "body { margin: 0.5rem; color: var(--gt-color-text); background: var(--gt-color-page); }\n",
    'preview.svg' => $svg,
] as $filename => $contents) {
    if (file_put_contents($directory . DIRECTORY_SEPARATOR . $filename, $contents) !== strlen($contents)) {
        throw new RuntimeException('The browser fixture file could not be written completely.');
    }
}
$socket = stream_socket_server('tcp://127.0.0.1:0', $errorCode, $errorMessage);
if (!is_resource($socket)) {
    throw new RuntimeException('A local browser test port could not be reserved.');
}
$address = stream_socket_get_name($socket, false);
fclose($socket);
if (!is_string($address) || !str_contains($address, ':')) {
    throw new RuntimeException('The local browser test port could not be resolved.');
}
$port = (int) substr((string) $address, strrpos((string) $address, ':') + 1);
// The server log goes to files: an unread pipe fills up and blocks the single-threaded server.
$server = proc_open([PHP_BINARY, '-S', '127.0.0.1:' . $port, '-t', $directory], [
    0 => ['pipe', 'r'],
    1 => ['file', $directory . DIRECTORY_SEPARATOR . 'server-stdout.log', 'wb'],
    2 => ['file', $directory . DIRECTORY_SEPARATOR . 'server-stderr.log', 'wb'],
], $pipes);
if (!is_resource($server)) {
    throw new RuntimeException('The local browser fixture server could not start.');
}

try {
    $ready = false;
    for ($attempt = 0; $attempt < 50; $attempt++) {
        $connection = @fsockopen('127.0.0.1', $port, $errorCode, $errorMessage, 0.1);
        if (is_resource($connection)) {
            fclose($connection);
            $ready = true;
            break;
        }
        usleep(100_000);
    }
    if (!$ready) {
        throw new RuntimeException('The local browser fixture server did not become ready.');
    }

    $checks = 0;
    $singleWidth = getenv('GT_MEDIA_BROWSER_WIDTH');
    if ($singleWidth === false && isset($argv[1])) {
        $singleWidth = $argv[1];
    }
    $widths = [1920, 1440, 1024, 768, 430, 390, 360];
    if ($singleWidth === false) {
        throw new RuntimeException('Pass one exact acceptance viewport width; CI runs each width in an isolated job.');
    }
    if (!ctype_digit($singleWidth) || !in_array((int) $singleWidth, $widths, true)) {
        throw new RuntimeException('A diagnostic viewport must match one of the seven acceptance widths.');
    }
    $widths = [(int) $singleWidth];
    foreach ($widths as $width) {
        foreach (['light' => 'index.html', 'dark' => 'index-dark.html'] as $theme => $page) {
            $result = runChromeAtViewport($chrome, $port, $directory, $width, $page);
            if ((int) ($result['scrollWidth'] ?? PHP_INT_MAX) > (int) ($result['innerWidth'] ?? 0) + 1) {
                throw new RuntimeException('MediaPicker has horizontal overflow at ' . $width . ' CSS pixels (' . $theme . ').');
            }
            if (($result['labelled'] ?? false) !== true || ($result['keyboardFocusable'] ?? false) !== true || ($result['form'] ?? false) !== true) {
                throw new RuntimeException('The media picker controls are not correctly labelled, focusable and submittable.');
            }
            foreach (['contrast', 'legendPageContrast', 'legendFieldsetContrast'] as $measure) {
                if ((float) ($result[$measure] ?? 0) < 4.5) {
                    throw new RuntimeException('MediaPicker ' . $measure . ' is below 4.5:1 in the ' . $theme . ' theme.');
                }
            }
            if (($result['darkPage'] ?? null) !== ($theme === 'dark')) {
                throw new RuntimeException('The ' . $theme . ' Design System theme was not applied to the fixture.');
            }
            if (($result['pickers'] ?? 0) !== 2 || ($result['uniqueIds'] ?? false) !== true
                || ($result['independentGroups'] ?? false) !== true || ($result['escapedLabel'] ?? false) !== true
            ) {
                throw new RuntimeException('Two pickers on one page must keep unique ids, separate groups and escaped text.');
            }
            $checks += 10;
        }
        $keyboard = runChrome($chrome, $port, $directory, $width, false, true, 'index.html', true);
        if (!is_array($keyboard) || ($keyboard['focusOutline'] ?? '') === 'none' || ($keyboard['submitted'] ?? '') !== 'asset=two') {
            throw new RuntimeException('Keyboard selection, focus indication or form submission failed at ' . $width . ' CSS pixels.');
        }
        $checks += 2;
    }
    $withoutJavascript = runChrome($chrome, $port, $directory, 390, true, false);
    if (!is_string($withoutJavascript) || str_contains($withoutJavascript, 'data-browser-result=') || str_contains($withoutJavascript, '<script')) {
        throw new RuntimeException('The no-JavaScript browser run unexpectedly executed the enhancement script.');
    }
    foreach (['type="radio"', 'name="asset"', '<button type="submit">Choose</button>'] as $expected) {
        if (!str_contains($withoutJavascript, $expected)) {
            throw new RuntimeException('The MediaPicker form fallback is incomplete without JavaScript.');
        }
        $checks++;
    }
    fwrite(STDOUT, 'MediaPicker browser checks passed: ' . $checks . ' assertions across ' . count($widths)
        . " exact CSS viewport(s), strict CSP and no-JavaScript fallback.\n");
} finally {
    proc_terminate($server);
    foreach ([1 => $pipes[1] ?? null, 2 => $pipes[2] ?? null] as $pipe) {
        if (is_resource($pipe)) {
            fclose($pipe);
        }
    }
    if (is_resource($pipes[0] ?? null)) {
        fclose($pipes[0]);
    }
    proc_close($server);
    removeOwnedTemporaryTree($directory);
}

/** @return array<string, mixed> */
function runChromeAtViewport(string $chrome, int $port, string $directory, int $targetWidth, string $page): array
{
    $result = runChrome($chrome, $port, $directory, $targetWidth, false, true, $page);
    if (!is_array($result) || (int) ($result['innerWidth'] ?? 0) !== $targetWidth) {
        throw new RuntimeException('Chrome DevTools did not establish the requested ' . $targetWidth . ' CSS-pixel viewport.');
    }

    return $result;
}

/** @return array<string, mixed>|string */
function runChrome(
    string $chrome,
    int $port,
    string $directory,
    int $viewportWidth,
    bool $disableJavascript,
    bool $parse = true,
    string $page = 'index.html',
    bool $keyboard = false,
): array|string {
    $profile = $directory . DIRECTORY_SEPARATOR . 'profile-' . $viewportWidth . '-' . bin2hex(random_bytes(4));
    $portSocket = stream_socket_server('tcp://127.0.0.1:0', $errorCode, $errorMessage);
    if (!is_resource($portSocket)) {
        throw new RuntimeException('A local Chrome DevTools port could not be reserved.');
    }
    $debugAddress = stream_socket_get_name($portSocket, false);
    fclose($portSocket);
    if (!is_string($debugAddress) || !str_contains($debugAddress, ':')) {
        throw new RuntimeException('The local Chrome DevTools port could not be resolved.');
    }
    $debugPort = (int) substr($debugAddress, strrpos($debugAddress, ':') + 1);
    $stdoutPath = $directory . DIRECTORY_SEPARATOR . 'chrome-' . $viewportWidth . '-stdout.txt';
    $stderrPath = $directory . DIRECTORY_SEPARATOR . 'chrome-' . $viewportWidth . '-stderr.txt';
    $command = [
        $chrome,
        '--headless=new',
        '--disable-gpu',
        '--no-first-run',
        '--no-default-browser-check',
        '--disable-background-networking',
        '--disable-extensions',
        '--remote-debugging-address=127.0.0.1',
        '--remote-debugging-port=' . $debugPort,
        '--user-data-dir=' . $profile,
        '--window-size=1280,900',
        'about:blank',
    ];
    $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['file', $stdoutPath, 'wb'], 2 => ['file', $stderrPath, 'wb']], $pipes);
    if (!is_resource($process)) {
        throw new RuntimeException('Chrome could not be started.');
    }
    if (is_resource($pipes[0] ?? null)) {
        fclose($pipes[0]);
    }
    $processStatus = proc_get_status($process);
    $processId = (int) ($processStatus['pid'] ?? 0);
    $socket = null;
    $failure = null;
    $result = null;

    try {
        $targets = [];
        $deadline = microtime(true) + 15;
        while (microtime(true) < $deadline) {
            $context = stream_context_create(['http' => ['timeout' => 0.25]]);
            $response = @file_get_contents('http://127.0.0.1:' . $debugPort . '/json/list', false, $context);
            if (is_string($response)) {
                $decoded = json_decode($response, true);
                if (is_array($decoded)) {
                    $targets = $decoded;
                    break;
                }
            }
            usleep(100_000);
        }
        $webSocketUrl = null;
        foreach ($targets as $target) {
            if (is_array($target) && ($target['type'] ?? null) === 'page' && is_string($target['webSocketDebuggerUrl'] ?? null)) {
                $webSocketUrl = $target['webSocketDebuggerUrl'];
                break;
            }
        }
        if (!is_string($webSocketUrl)) {
            throw new RuntimeException('Chrome did not expose a page target through its local DevTools endpoint.');
        }
        $socket = connectDevTools($webSocketUrl);
        $messageId = 0;
        cdpCommand($socket, $messageId, 'Page.enable');
        cdpCommand($socket, $messageId, 'Runtime.enable');
        cdpCommand($socket, $messageId, 'Emulation.setDeviceMetricsOverride', [
            'width' => $viewportWidth,
            'height' => 900,
            'deviceScaleFactor' => 1,
            'mobile' => false,
        ]);
        if ($disableJavascript) {
            cdpCommand($socket, $messageId, 'Emulation.setScriptExecutionDisabled', ['value' => true]);
        }
        cdpCommand($socket, $messageId, 'Page.navigate', [
            'url' => 'http://127.0.0.1:' . $port . '/' . ($disableJavascript ? 'index-nojs.html' : $page),
        ]);
        $expression = $parse
            ? 'document.documentElement.dataset.browserResult || ""'
            : 'document.readyState === "complete" ? document.documentElement.outerHTML : ""';
        $value = '';
        $deadline = microtime(true) + 10;
        while (microtime(true) < $deadline) {
            $evaluation = cdpCommand($socket, $messageId, 'Runtime.evaluate', [
                'expression' => $expression,
                'returnByValue' => true,
            ]);
            $candidate = $evaluation['result']['value'] ?? null;
            if (is_string($candidate) && $candidate !== '') {
                $value = $candidate;
                break;
            }
            usleep(100_000);
        }
        if ($value === '') {
            throw new RuntimeException('Chrome DevTools did not return the rendered browser fixture before timeout.');
        }
        if ($keyboard) {
            $result = keyboardSelectAndSubmit($socket, $messageId);
        } elseif (!$parse) {
            $result = $value;
        } else {
            $decoded = json_decode($value, true);
            if (!is_array($decoded)) {
                throw new RuntimeException('Chrome returned malformed browser assertion data.');
            }
            $result = $decoded;
        }
    } catch (Throwable $exception) {
        $failure = $exception;
    } finally {
        if (is_resource($socket)) {
            try {
                cdpCommand($socket, $messageId, 'Browser.close');
            } catch (Throwable) {
                // Closing the browser is best effort after a DevTools failure.
            }
            fclose($socket);
        }
        $deadline = microtime(true) + 5;
        $running = true;
        while ($running && microtime(true) < $deadline) {
            $running = proc_get_status($process)['running'];
            if ($running) {
                usleep(100_000);
            }
        }
        if ($running && PHP_OS_FAMILY === 'Windows' && $processId > 0) {
            $killPipes = [];
            $killer = proc_open(['taskkill', '/PID', (string) $processId, '/T', '/F'], [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ], $killPipes);
            if (is_resource($killer)) {
                foreach ($killPipes as $pipe) {
                    if (is_resource($pipe)) {
                        fclose($pipe);
                    }
                }
                proc_close($killer);
            }
        } elseif ($running) {
            proc_terminate($process, 9);
        }
        proc_close($process);
    }

    if ($failure instanceof Throwable) {
        $error = is_file($stderrPath) ? file_get_contents($stderrPath) : false;
        throw new RuntimeException($failure->getMessage() . (is_string($error) ? ' Chrome: ' . substr($error, 0, 800) : ''), 0, $failure);
    }
    if (is_array($result) || is_string($result)) {
        return $result;
    }

    throw new RuntimeException('Chrome completed without returning browser assertion data.');
}

/** @param resource $socket */
function connectDevTools(string $url)
{
    $parts = parse_url($url);
    if (!is_array($parts) || !is_string($parts['host'] ?? null) || !is_int($parts['port'] ?? null)) {
        throw new RuntimeException('Chrome returned an invalid DevTools WebSocket URL.');
    }
    $path = (string) ($parts['path'] ?? '/');
    if (is_string($parts['query'] ?? null)) {
        $path .= '?' . $parts['query'];
    }
    $socket = @stream_socket_client('tcp://127.0.0.1:' . $parts['port'], $errorCode, $errorMessage, 5);
    if (!is_resource($socket)) {
        throw new RuntimeException('The local Chrome DevTools WebSocket could not connect.');
    }
    stream_set_timeout($socket, 10);
    $key = base64_encode(random_bytes(16));
    $request = "GET " . $path . " HTTP/1.1\r\n"
        . 'Host: 127.0.0.1:' . $parts['port'] . "\r\n"
        . "Upgrade: websocket\r\nConnection: Upgrade\r\n"
        . 'Sec-WebSocket-Key: ' . $key . "\r\nSec-WebSocket-Version: 13\r\n\r\n";
    if (fwrite($socket, $request) !== strlen($request)) {
        fclose($socket);
        throw new RuntimeException('The Chrome DevTools WebSocket handshake could not be sent.');
    }
    $statusLine = fgets($socket);
    if (!is_string($statusLine) || !str_contains($statusLine, ' 101 ')) {
        fclose($socket);
        throw new RuntimeException('Chrome rejected the local DevTools WebSocket handshake.');
    }
    while (($header = fgets($socket)) !== false && $header !== "\r\n") {
        // Read the handshake headers before parsing WebSocket frames.
    }

    return $socket;
}

/** @param resource $socket @param array<string, mixed> $parameters @return array<string, mixed> */
function cdpCommand($socket, int &$messageId, string $method, array $parameters = []): array
{
    $messageId++;
    $command = ['id' => $messageId, 'method' => $method];
    if ($parameters !== []) {
        $command['params'] = $parameters;
    }
    $encoded = json_encode($command, JSON_THROW_ON_ERROR);
    websocketSend($socket, $encoded);
    while (true) {
        $message = json_decode(websocketReadMessage($socket), true);
        if (!is_array($message) || ($message['id'] ?? null) !== $messageId) {
            continue;
        }
        if (is_array($message['error'] ?? null)) {
            $errorMessage = is_string($message['error']['message'] ?? null) ? $message['error']['message'] : 'unknown protocol error';
            throw new RuntimeException('Chrome DevTools command failed: ' . $method . ': ' . $errorMessage . '.');
        }

        return is_array($message['result'] ?? null) ? $message['result'] : [];
    }
}

/**
 * Focus the checked radio with Tab, move the selection with a trusted ArrowDown key, Tab through the second
 * picker's group to the submit button, then submit the form with Enter.
 *
 * @param resource $socket
 * @return array{focusOutline: string, submitted: string}
 */
function keyboardSelectAndSubmit($socket, int &$messageId): array
{
    $key = static function (string $key, int $code) use ($socket, &$messageId): void {
        foreach (['rawKeyDown', 'keyUp'] as $type) {
            cdpCommand($socket, $messageId, 'Input.dispatchKeyEvent', [
                'type' => $type, 'key' => $key, 'code' => $key, 'windowsVirtualKeyCode' => $code, 'nativeVirtualKeyCode' => $code,
            ]);
        }
        if ($key === 'Enter') {
            cdpCommand($socket, $messageId, 'Input.dispatchKeyEvent', ['type' => 'char', 'text' => "\r", 'key' => 'Enter']);
        }
    };
    $evaluate = static function (string $expression) use ($socket, &$messageId): string {
        $evaluation = cdpCommand($socket, $messageId, 'Runtime.evaluate', ['expression' => $expression, 'returnByValue' => true]);
        $value = $evaluation['result']['value'] ?? '';

        return is_string($value) ? $value : '';
    };
    $key('Tab', 9);
    $focused = $evaluate('document.activeElement?.value ?? ""');
    $key('ArrowDown', 40);
    $outline = $evaluate('(() => { const label = document.activeElement?.closest("label"); return label ? getComputedStyle(label).outlineStyle : "none"; })()');
    $selected = $evaluate('document.querySelector("input[name=asset]:checked")?.value ?? ""');
    $key('Tab', 9);
    $key('Tab', 9);
    $onButton = $evaluate('document.activeElement?.type ?? ""') === 'submit';
    $key('Enter', 13);
    $submitted = '';
    $deadline = microtime(true) + 5;
    while (microtime(true) < $deadline && $submitted === '') {
        usleep(100_000);
        $submitted = $evaluate('document.documentElement.dataset.submitted ?? ""');
    }

    return ['focusOutline' => $focused === 'one' && $selected === 'two' && $onButton ? $outline : 'none', 'submitted' => $submitted];
}

/** @param resource $socket */
function websocketSend($socket, string $payload, int $opcode = 1): void
{
    $length = strlen($payload);
    if ($length > 65_535) {
        throw new RuntimeException('A Chrome DevTools WebSocket message exceeded the local test limit.');
    }
    $mask = random_bytes(4);
    $header = chr(0x80 | $opcode) . ($length < 126 ? chr(0x80 | $length) : chr(0x80 | 126) . pack('n', $length));
    $masked = '';
    for ($index = 0; $index < $length; $index++) {
        $masked .= chr(ord($payload[$index]) ^ ord($mask[$index % 4]));
    }
    $frame = $header . $mask . $masked;
    if (fwrite($socket, $frame) !== strlen($frame)) {
        throw new RuntimeException('A Chrome DevTools WebSocket message could not be sent completely.');
    }
}

/** @param resource $socket */
function websocketReadMessage($socket): string
{
    while (true) {
        $header = readSocketBytes($socket, 2);
        $first = ord($header[0]);
        $second = ord($header[1]);
        $opcode = $first & 0x0F;
        $final = ($first & 0x80) !== 0;
        $masked = ($second & 0x80) !== 0;
        $length = $second & 0x7F;
        if ($length === 126) {
            $unpacked = unpack('nlength', readSocketBytes($socket, 2));
            $length = (int) ($unpacked['length'] ?? 0);
        } elseif ($length === 127) {
            throw new RuntimeException('A Chrome DevTools frame exceeded the local test limit.');
        }
        if ($length > 65_535) {
            throw new RuntimeException('A Chrome DevTools frame exceeded the local test limit.');
        }
        $mask = $masked ? readSocketBytes($socket, 4) : '';
        $payload = readSocketBytes($socket, $length);
        if ($masked) {
            $unmasked = '';
            for ($index = 0; $index < $length; $index++) {
                $unmasked .= chr(ord($payload[$index]) ^ ord($mask[$index % 4]));
            }
            $payload = $unmasked;
        }
        if ($opcode === 9) {
            websocketSend($socket, $payload, 10);
            continue;
        }
        if ($opcode === 8) {
            throw new RuntimeException('Chrome closed its DevTools WebSocket.');
        }
        if ($opcode !== 1 || !$final) {
            throw new RuntimeException('Chrome returned an unsupported DevTools WebSocket frame.');
        }

        return $payload;
    }
}

/** @param resource $socket */
function readSocketBytes($socket, int $length): string
{
    $result = '';
    while (strlen($result) < $length) {
        $chunk = fread($socket, $length - strlen($result));
        if (!is_string($chunk) || $chunk === '') {
            throw new RuntimeException('The Chrome DevTools WebSocket ended unexpectedly.');
        }
        $result .= $chunk;
    }

    return $result;
}

function removeOwnedTemporaryTree(string $directory): void
{
    if (!is_dir($directory)) {
        return;
    }
    $resolved = realpath($directory);
    $temporaryRoot = realpath(sys_get_temp_dir());
    if ($resolved === false || $temporaryRoot === false || dirname($resolved) !== $temporaryRoot
        || !str_starts_with(basename($resolved), 'gt-media-browser-')
    ) {
        throw new RuntimeException('The browser test refused to remove a path outside its owned temporary directory.');
    }
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($resolved, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST,
    );
    foreach ($iterator as $entry) {
        if (!$entry instanceof SplFileInfo) {
            continue;
        }
        if ($entry->isDir() && !$entry->isLink()) {
            rmdir($entry->getPathname());
        } else {
            unlink($entry->getPathname());
        }
    }
    rmdir($resolved);
}
