<?php

declare(strict_types=1);

const KEY_PATTERN = '/^[a-z0-9_]+(\.[a-z0-9_]+)+$/';
const EM_DASH = "\u{2014}";
const CLIENT_FACING_EXCEPTIONS = '/(HttpException|AuthenticationException|AccessDeniedException)$|^\\\\?Exception$/';
const PHP_TOOL_DIRECTIVE = '/^(\/\/|#|\/\*\*?)\s*@(phpstan-ignore(-next-line|-line)?|psalm-suppress)(\s+[A-Za-z][\w.\\\-]*(\s*,\s*[A-Za-z][\w.\\\-]*)*)?\s*(\*\/)?$/';
const LINE_COMMENT_ALLOWED = '/^\s*(#!|###[<>]|#\s*(shellcheck\s|syntax=|escape=|check=))/';
const INLINE_COMMENT_ALLOWED = '/^#\s*(v?\d+(\.\d+)*(-[\w.]+)?|shellcheck\s.*)$/';
const COMMENT_FILE_PATTERN = '/(\.(ya?ml|sh|bash|twig|xml|dist|sample|test|gitignore|dockerignore)|Dockerfile|Caddyfile|\.env[\w.]*)$/';
const TEXT_FILE_PATTERN = '/\.(php|ya?ml|sh|bash|twig|xml|dist|sample|test|json|md|gitignore|dockerignore)$|Dockerfile$|Caddyfile$|\.env[\w.]*$/';
const MESSAGE_SCOPE = '#^src/#';
const TEMPLATE_SCOPE = '#^templates/.*\.twig$#';

function fail(string $message): never
{
    fwrite(STDERR, $message . "\n");
    exit(2);
}

function listFiles(string $root, array $explicit): array
{
    if ($explicit !== []) {
        return $explicit;
    }

    $output = [];
    exec('git -C ' . escapeshellarg($root) . ' ls-files', $output, $status);
    if ($status !== 0) {
        fail('git ls-files failed');
    }

    return $output;
}

function loadLines(string $path): array
{
    if (!is_file($path)) {
        return [];
    }

    return array_values(array_filter(array_map('trim', file($path, FILE_IGNORE_NEW_LINES)), static fn (string $line): bool => $line !== ''));
}

function stripQuoted(string $line): string
{
    return preg_replace('/"(?:[^"\\\\]|\\\\.)*"|\'(?:[^\'\\\\]|\\\\.)*\'/', '""', $line);
}

function phpComments(string $source, string $path): array
{
    $found = [];

    foreach (token_get_all($source) as $token) {
        if (!is_array($token) || !in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
            continue;
        }

        $text = $token[1];
        $isDtoVar = str_starts_with($path, 'src/DTO/') && $token[0] === T_DOC_COMMENT && preg_match('/^\/\*\*\s*(\*\s*)?@var\s[^@]*\*\/$/s', trim($text)) === 1;
        if ($isDtoVar || preg_match(PHP_TOOL_DIRECTIVE, trim($text)) === 1) {
            continue;
        }

        $found[] = [$token[2], trim(strtok($text, "\n"))];
    }

    return $found;
}

function textComments(string $source, string $path): array
{
    $found = [];
    $isTwig = str_ends_with($path, '.twig');
    $isXml = str_ends_with($path, '.xml') || str_ends_with($path, '.dist');

    foreach (explode("\n", $source) as $index => $line) {
        $number = $index + 1;

        if ($isTwig && str_contains($line, '{#')) {
            $found[] = [$number, trim($line)];
            continue;
        }

        if (($isTwig || $isXml) && str_contains($line, '<!--')) {
            $found[] = [$number, trim($line)];
            continue;
        }

        if ($isXml) {
            continue;
        }

        if (preg_match('/^\s*#/', $line) === 1) {
            if (preg_match(LINE_COMMENT_ALLOWED, $line) !== 1) {
                $found[] = [$number, trim($line)];
            }
            continue;
        }

        if ($isTwig) {
            continue;
        }

        $stripped = stripQuoted($line);
        if (preg_match('/\s(#.*)$/', $stripped, $match) === 1 && preg_match(INLINE_COMMENT_ALLOWED, $match[1]) !== 1) {
            $found[] = [$number, trim($line)];
        }
    }

    return $found;
}

function stripTwigCalls(string $expression): string
{
    while (preg_match('/(?:\|\s*(?:date|join|split|replace|trans)|\battribute|_self\.\w+)\s*\(/', $expression, $match, PREG_OFFSET_CAPTURE) === 1) {
        $start = $match[0][1];
        $end = $start + strlen($match[0][0]);
        $length = strlen($expression);
        $depth = 1;
        $quote = null;

        for (; $end < $length && $depth > 0; $end++) {
            $char = $expression[$end];
            if ($quote !== null) {
                if ($char === '\\') {
                    $end++;
                } elseif ($char === $quote) {
                    $quote = null;
                }
            } elseif ($char === '"' || $char === "'") {
                $quote = $char;
            } elseif ($char === '(') {
                $depth++;
            } elseif ($char === ')') {
                $depth--;
            }
        }

        $expression = substr($expression, 0, $start) . ' ' . substr($expression, $end);
    }

    return $expression;
}

function hasVisibleLetters(string $text): bool
{
    $text = preg_replace('/&(?:[a-zA-Z][a-zA-Z0-9]*|#\d+|#x[0-9a-fA-F]+);/', ' ', $text);

    return preg_match('/\p{L}/u', $text) === 1;
}

function hasDisplayedLiteral(string $expression): bool
{
    $expression = preg_replace('/(?:==|!=)\s*(?:\'[^\']*\'|"[^"]*")/', ' ', stripTwigCalls($expression));
    preg_match_all('/\'((?:[^\'\\\\]|\\\\.)*)\'|"((?:[^"\\\\]|\\\\.)*)"/', $expression, $matches);

    foreach (array_merge($matches[1], $matches[2]) as $value) {
        if ($value !== '' && preg_match('/\p{L}/u', $value) === 1 && preg_match(KEY_PATTERN, $value) !== 1) {
            return true;
        }
    }

    return false;
}

function templateLiterals(string $source): array
{
    $blank = static fn (array $match): string => preg_replace('/[^\n]/', ' ', $match[0]);
    $source = preg_replace_callback('/<style\b.*?<\/style>|\{#.*?#\}/s', $blank, $source);
    $lineOf = static fn (int $offset): int => substr_count($source, "\n", 0, $offset) + 1;
    $summary = static fn (string $text): string => trim(preg_replace('/\s+/', ' ', $text));
    $found = [];

    preg_match_all('/<[a-zA-Z][^>]*>/', $source, $tags, PREG_OFFSET_CAPTURE);
    foreach ($tags[0] as [$tag, $offset]) {
        preg_match_all('/\b(?:alt|title|aria-label|placeholder)\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/i', $tag, $attributes, PREG_SET_ORDER);
        foreach ($attributes as $attribute) {
            $value = preg_replace('/\{\{.*?\}\}|\{%.*?%\}/s', ' ', ($attribute[1] ?? '') . ($attribute[2] ?? ''));
            if (hasVisibleLetters($value)) {
                $found[] = [$lineOf($offset), $summary($attribute[0])];
            }
        }
    }

    preg_match_all('/\{\{.*?\}\}|\{%-?\s*set\b.*?%\}/s', $source, $expressions, PREG_OFFSET_CAPTURE);
    foreach ($expressions[0] as [$expression, $offset]) {
        if (hasDisplayedLiteral($expression)) {
            $found[] = [$lineOf($offset), $summary($expression)];
        }
    }

    $blanked = preg_replace_callback('/\{\{.*?\}\}|\{%.*?%\}|<[^>]*>/s', $blank, $source);
    foreach (explode("\n", $blanked) as $index => $line) {
        if (hasVisibleLetters($line)) {
            $found[] = [$index + 1, $summary($line)];
        }
    }

    return $found;
}

function messageLiterals(string $source): array
{
    $tokens = array_values(array_filter(token_get_all($source), static fn ($token): bool => !is_array($token) || !in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)));
    $count = count($tokens);
    $found = [];

    $literal = static function ($token): ?string {
        if (is_array($token) && $token[0] === T_CONSTANT_ENCAPSED_STRING) {
            return substr($token[1], 1, -1);
        }

        if (is_array($token) && $token[0] === T_ENCAPSED_AND_WHITESPACE) {
            return $token[1];
        }

        return null;
    };

    $valueAt = static function (int $index) use ($tokens, $literal): ?string {
        if (($tokens[$index] ?? null) === '"') {
            return $literal($tokens[$index + 1] ?? null);
        }

        return $literal($tokens[$index] ?? null);
    };

    for ($i = 0; $i < $count; $i++) {
        $token = $tokens[$i];

        if (is_array($token) && $token[0] === T_STRING && $token[1] === 'message' && ($tokens[$i + 1] ?? null) === ':' && ($tokens[$i + 2] ?? null) !== ':') {
            $value = $valueAt($i + 2);
            if ($value !== null && $value !== '' && preg_match(KEY_PATTERN, $value) !== 1) {
                $found[] = [$token[2], $value];
            }
            continue;
        }

        if (is_array($token) && $token[0] === T_CONSTANT_ENCAPSED_STRING && in_array($token[1], ["'msg'", '"msg"'], true) && is_array($tokens[$i + 1] ?? null) && $tokens[$i + 1][0] === T_DOUBLE_ARROW) {
            $value = $valueAt($i + 2);
            if ($value !== null && $value !== '' && preg_match(KEY_PATTERN, $value) !== 1) {
                $found[] = [$token[2], $value];
            }
            continue;
        }

        $name = '';
        $j = $i + 1;

        $isFactory = is_array($token) && $token[0] === T_STRING && in_array($token[1], ['createNotFoundException', 'createAccessDeniedException'], true);

        if ($isFactory) {
            $name = $token[1];
        } elseif (is_array($token) && $token[0] === T_NEW) {
            while (is_array($tokens[$j] ?? null) && in_array($tokens[$j][0], [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_NS_SEPARATOR], true)) {
                $name .= $tokens[$j][1];
                $j++;
            }
        }

        if ($name === '' || (!$isFactory && preg_match(CLIENT_FACING_EXCEPTIONS, $name) !== 1) || ($tokens[$j] ?? null) !== '(') {
            continue;
        }

        $depth = 0;
        for (; $j < $count; $j++) {
            $current = $tokens[$j];
            if ($current === '(') {
                $depth++;
            } elseif ($current === ')') {
                $depth--;
                if ($depth === 0) {
                    break;
                }
            } else {
                $value = $literal($current);
                if ($value !== null && $value !== '' && preg_match(KEY_PATTERN, $value) !== 1 && !preg_match('/^[A-Z][a-z]+$/', $value)) {
                    $found[] = [$current[2], $value];
                }
            }
        }
    }

    return $found;
}

$arguments = array_slice($argv, 1);
$guard = array_shift($arguments) ?? '';
$options = ['root' => getcwd(), 'baseline' => null, 'base-file' => null, 'write-baseline' => false];
$files = [];

foreach ($arguments as $argument) {
    if (preg_match('/^--(root|baseline|base-file)=(.*)$/', $argument, $match) === 1) {
        $options[$match[1]] = $match[2];
    } elseif ($argument === '--write-baseline') {
        $options['write-baseline'] = true;
    } else {
        $files[] = $argument;
    }
}

$root = rtrim((string) $options['root'], '/');
$files = $guard === 'baseline-growth' ? [] : array_values(array_filter(listFiles($root, $files), static fn (string $file): bool => is_file($root . '/' . $file)));

$violations = [];

switch ($guard) {
    case 'comments':
        foreach ($files as $file) {
            $source = file_get_contents($root . '/' . $file);
            if (str_ends_with($file, '.php')) {
                $found = phpComments($source, $file);
            } elseif (preg_match(COMMENT_FILE_PATTERN, $file) === 1 || str_starts_with(basename($file), '.')) {
                $found = textComments($source, $file);
            } else {
                continue;
            }
            foreach ($found as [$line, $text]) {
                $violations[] = "{$file}:{$line}: comment: {$text}";
            }
        }
        break;

    case 'dashes':
        foreach ($files as $file) {
            if (preg_match(TEXT_FILE_PATTERN, $file) !== 1) {
                continue;
            }
            foreach (explode("\n", file_get_contents($root . '/' . $file)) as $index => $line) {
                if (str_contains($line, EM_DASH)) {
                    $violations[] = $file . ':' . ($index + 1) . ': em dash';
                }
            }
        }
        break;

    case 'messages':
        $current = [];
        foreach ($files as $file) {
            if (preg_match(TEMPLATE_SCOPE, $file) === 1) {
                foreach (templateLiterals(file_get_contents($root . '/' . $file)) as [$line, $text]) {
                    $current[] = $file . '|' . $text;
                }
                continue;
            }

            if (!str_ends_with($file, '.php') || preg_match(MESSAGE_SCOPE, $file) !== 1) {
                continue;
            }
            foreach (messageLiterals(file_get_contents($root . '/' . $file)) as [, $value]) {
                $current[] = $file . '|' . trim($value);
            }
        }
        sort($current);

        if ($options['write-baseline']) {
            file_put_contents((string) $options['baseline'], $current === [] ? '' : implode("\n", $current) . "\n");
            echo count($current) . " literal(s) written\n";
            exit(0);
        }

        $baseline = $options['baseline'] !== null ? loadLines((string) $options['baseline']) : [];
        $remaining = array_count_values($baseline);
        foreach ($current as $entry) {
            if (($remaining[$entry] ?? 0) > 0) {
                $remaining[$entry]--;
                continue;
            }
            $violations[] = "hard-coded message not in the baseline: {$entry}";
        }
        foreach ($remaining as $entry => $left) {
            if ($left > 0) {
                $violations[] = "stale baseline entry (remove it): {$entry}";
            }
        }
        break;

    case 'baseline-growth':
        if ($options['baseline'] === null || $options['base-file'] === null) {
            fail('baseline-growth needs --baseline and --base-file');
        }
        $countLines = static fn (string $path): int => count(loadLines($path));
        $before = $countLines((string) $options['base-file']);
        $after = $countLines((string) $options['baseline']);
        echo "baseline lines: base {$before}, branch {$after}\n";
        if ($after > $before) {
            $violations[] = 'the baseline grew from ' . $before . ' to ' . $after . ' lines: fix the new literals instead of adding them';
        }
        break;

    default:
        fail('usage: guard.php comments|dashes|messages|baseline-growth [--root=DIR] [--baseline=FILE] [--write-baseline] [files...]');
}

if ($violations !== []) {
    fwrite(STDERR, implode("\n", $violations) . "\n");
    fwrite(STDERR, count($violations) . " violation(s) for guard '{$guard}'\n");
    exit(1);
}

echo "guard '{$guard}': ok (" . count($files) . " files)\n";
