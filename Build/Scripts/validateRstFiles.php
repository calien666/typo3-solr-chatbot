<?php

declare(strict_types=1);

/*
 * Checks every .rst file below Documentation/ for headline adornments whose length differs from the length
 * of their headline, which the documentation rules of this repository forbid.
 *
 * Called by "Build/Scripts/runTests.sh -s checkRst" from the repository root. Exits with 1 and lists the
 * offending lines when a headline is found whose adornment is longer or shorter than the headline, or when
 * no .rst file is found at all.
 */

$directory = $argv[1] ?? 'Documentation';
$adornment = '/^([=\-`:\'"~^_*+#<>.])\1+$/';

$files = new RegexIterator(
    new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)),
    '/\.rst$/'
);

$checked = 0;
$errors = [];
foreach ($files as $file) {
    $checked++;
    $lines = file((string)$file, FILE_IGNORE_NEW_LINES);
    if ($lines === false) {
        $errors[] = sprintf('%s: not readable', $file);
        continue;
    }
    foreach ($lines as $index => $line) {
        $title = rtrim($line);
        $next = rtrim($lines[$index + 1] ?? '');
        if ($title === '' || ctype_space($line[0] ?? ' ') || preg_match($adornment, $title) === 1) {
            continue;
        }
        if (preg_match($adornment, $next) !== 1) {
            continue;
        }
        if (mb_strlen($next) !== mb_strlen($title)) {
            $errors[] = sprintf(
                '%s:%d: adornment of %d characters for the headline "%s" of %d characters',
                $file,
                $index + 2,
                mb_strlen($next),
                $title,
                mb_strlen($title)
            );
        }
        $previous = rtrim($lines[$index - 1] ?? '');
        if ($index > 0 && preg_match($adornment, $previous) === 1 && mb_strlen($previous) !== mb_strlen($title)) {
            $errors[] = sprintf('%s:%d: overline length differs from the headline "%s"', $file, $index, $title);
        }
    }
}

if ($checked === 0) {
    echo sprintf('No .rst file found below %s.', $directory) . PHP_EOL;
    exit(1);
}

foreach ($errors as $error) {
    echo $error . PHP_EOL;
}
echo sprintf('%d files checked, %d errors.', $checked, count($errors)) . PHP_EOL;
exit($errors === [] ? 0 : 1);
