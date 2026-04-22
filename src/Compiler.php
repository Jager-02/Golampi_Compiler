<?php

declare(strict_types=1);

namespace App;

use Antlr\Antlr4\Runtime\CommonTokenStream;
use Antlr\Antlr4\Runtime\InputStream;
use App\Utils\LexerErrorListener;
use App\Utils\ParserErrorListener;
use GolampiLexer;
use GolampiParser;

final class Compiler
{
    /**
     * Compila el código fuente y retorna el resultado del análisis léxico/sintáctico.
     *
     * @return array{success: bool, errors: list<array{type: string, line: int, column: int, message: string}>}
     */
    public function compile(string $sourceCode): array
    {
        $input = InputStream::fromString($sourceCode);

        $lexer = new GolampiLexer($input);
        $lexer->removeErrorListeners();
        $lexerErrors = new LexerErrorListener();
        $lexer->addErrorListener($lexerErrors);

        $tokenStream = new CommonTokenStream($lexer);

        $parser = new GolampiParser($tokenStream);
        $parser->removeErrorListeners();
        $parserErrors = new ParserErrorListener();
        $parser->addErrorListener($parserErrors);

        $tree = $parser->program();

        $semanticVisitor = new \App\Semantic\SemanticVisitor();
        $semanticErrors  = $semanticVisitor->analyze($tree);

        $errors  = array_merge(
            $lexerErrors->getErrors(),
            $parserErrors->getErrors(),
            $semanticErrors,
        );
        $success = count($errors) === 0;

        if ($success) {
            $codegen  = new \App\Codegen\ARM64Visitor();
            $codegen->visit($tree);
            $assembly = $codegen->getOutput();
        } else {
            $assembly = '';
        }

        return [
            'success'  => $success,
            'errors'   => $errors,
            'symbols'  => $semanticVisitor->getGlobalEnvironment(),
            'assembly' => $assembly,
        ];
    }
}
