<?php

declare(strict_types=1);

/*
 * Fails when a method of a test class starts with "test". Tests are marked with the #[Test] attribute and named
 * after the behaviour they prove. Derived from the check of web-vision/deepltranslate-core.
 */

use PhpParser\Node;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitorAbstract;
use PhpParser\ParserFactory;
use Symfony\Component\Console\Output\ConsoleOutput;
use Symfony\Component\Finder\Finder;

require_once __DIR__ . '/../../.Build/vendor/autoload.php';

final class TestMethodPrefixVisitor extends NodeVisitorAbstract
{
    /** @var array<int, string> */
    public array $matches = [];

    public function enterNode(Node $node): null
    {
        if ($node instanceof Node\Stmt\ClassMethod && str_starts_with($node->name->name, 'test')) {
            $this->matches[$node->getStartLine()] = $node->name->name;
        }
        return null;
    }
}

$parser = (new ParserFactory())->createForNewestSupportedVersion();
$finder = (new Finder())
    ->files()
    ->in([
        __DIR__ . '/../../Tests/Unit/',
        __DIR__ . '/../../Tests/Functional/',
    ])
    ->name('/Test\.php$/');
$output = new ConsoleOutput();

$errors = [];
foreach ($finder as $file) {
    $visitor = new TestMethodPrefixVisitor();
    $traverser = new NodeTraverser();
    $traverser->addVisitor($visitor);
    $traverser->traverse($parser->parse($file->getContents()) ?? []);
    if ($visitor->matches !== []) {
        $errors[$file->getRealPath()] = $visitor->matches;
    }
}

foreach ($errors as $file => $matches) {
    $output->writeln('<error>Methods starting with "test" in ' . $file . '</error>');
    foreach ($matches as $line => $methodName) {
        $output->writeln('  ' . $methodName . ', line ' . $line);
    }
}
exit($errors === [] ? 0 : 1);
