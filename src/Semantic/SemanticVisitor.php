<?php

declare(strict_types=1);

namespace App\Semantic;

use Antlr\Antlr4\Runtime\Tree\ParseTree;

final class SemanticVisitor extends \GolampiBaseVisitor
{
    private Environment $globalEnv;
    private Environment $currentEnv;
    private ?string     $currentReturnType = null;

    /** @var array<int, array{type: string, line: int, column: int, message: string}> */
    private array $errors = [];

    /** @var array<int, Symbol> All symbols declared across all scopes */
    private array $allSymbols = [];

    public function __construct()
    {
        $this->globalEnv  = new Environment('global');
        $this->currentEnv = $this->globalEnv;

        foreach ([
            'len'    => 'int32',
            'now'    => 'string',
            'substr' => 'string',
            'typeOf' => 'string',
        ] as $name => $type) {
            $this->globalEnv->declare($name, new Symbol(
                name:      $name,
                type:      $type,
                scopeName: 'global',
                category:  'funcion',
                value:     null,
                line:      0,
                column:    0,
            ));
        }
    }

    public function getGlobalEnvironment(): Environment
    {
        return $this->globalEnv;
    }

    /** @return array<int, Symbol> */
    public function getAllSymbols(): array
    {
        return $this->allSymbols;
    }

    /**
     * Punto de entrada del análisis semántico.
     *
     * @return array<int, array{type: string, line: int, column: int, message: string}>
     */
    public function analyze(ParseTree $tree): array
    {
        $this->hoistFunctions($tree);
        $this->visit($tree);

        return $this->errors;
    }

    /**
     * First Pass: registra todas las funciones en el entorno global antes
     * de recorrer sus cuerpos, permitiendo llamadas hacia adelante.
     */
    private function hoistFunctions(ParseTree $tree): void
    {
        $childCount = $tree->getChildCount();

        for ($i = 0; $i < $childCount; $i++) {
            $child = $tree->getChild($i);

            if (!$child instanceof \Context\FuncDeclContext) {
                // declaration wraps funcDecl — desciende un nivel si es necesario
                if ($child instanceof \Context\DeclarationContext) {
                    $inner = $child->getChild(0);
                    if ($inner instanceof \Context\FuncDeclContext) {
                        $this->registerFunction($inner);
                    }
                }
                continue;
            }

            $this->registerFunction($child);
        }
    }

    private function registerFunction(\Context\FuncDeclContext $ctx): void
    {
        $idNode = $ctx->ID();

        if ($idNode === null) {
            return;
        }

        $token  = $idNode->getSymbol();
        $name   = $token->getText();
        $line   = $token->getLine();
        $column = $token->getCharPositionInLine();

        // Extraer tipo de retorno de la firma
        $returnType = 'void';
        if ($ctx->typeList() !== null) {
            $retTypes = $ctx->typeList()->type();
            if (!empty($retTypes)) {
                $returnType = $this->resolveTypeName($retTypes[0]);
            }
        }

        // Extraer tipos de parámetros (uno por cada ID en cada grupo param)
        $paramTypes = [];
        if ($ctx->params() !== null) {
            foreach ($ctx->params()->param() as $param) {
                $pType    = $this->resolveTypeName($param->type());
                $idCount  = count($param->idList()->ID());
                for ($i = 0; $i < $idCount; $i++) {
                    $paramTypes[] = $pType;
                }
            }
        }

        $symbol = new Symbol(
            name:          $name,
            type:          $returnType,
            scopeName:     'global',
            category:      'funcion',
            value:         null,
            line:          $line,
            column:        $column,
            params:        $paramTypes,
            isUserDefined: true,
        );

        $this->allSymbols[] = $symbol;
        if (!$this->globalEnv->declare($name, $symbol)) {
            $this->addError("La función '{$name}' ya fue declarada.", $line, $column);
        }
    }

    // ─── Constantes ──────────────────────────────────────────────────────────────

    public function visitConstDecl(\Context\ConstDeclContext $context): mixed
    {
        $token        = $context->ID()->getSymbol();
        $name         = $token->getText();
        $line         = $token->getLine();
        $column       = $token->getCharPositionInLine();
        $declaredType = $this->resolveTypeName($context->type());
        $exprType     = $this->visit($context->expr()) ?? 'nil';

        if ($exprType !== 'nil' && $exprType !== $declaredType) {
            $this->addError(
                "Tipo incompatible en constante '{$name}': se declaró '{$declaredType}' pero la expresión es '{$exprType}'.",
                $line,
                $column,
            );
        }

        $symbol = new Symbol(
            name:       $name,
            type:       $declaredType,
            scopeName:  $this->currentEnv->name,
            category:   'constante',
            value:      null,
            line:       $line,
            column:     $column,
            isConstant: true,
        );

        if (!$this->declareSymbol($name, $symbol)) {
            $this->addError("Identificador '{$name}' ya fue declarado en este ámbito.", $line, $column);
        }

        return null;
    }

    // ─── Asignación (exprStmt) ────────────────────────────────────────────────

    public function visitExprStmt(\Context\ExprStmtContext $context): mixed
    {
        $exprs = $context->expr();

        // Sin operador de asignación: llamada de función u otra expresión suelta
        if (count($exprs) === 1) {
            $this->visit($exprs[0]);
            return null;
        }

        $lhs = $exprs[0];
        $rhs = $exprs[1];

        // Proteger constantes ante reasignación simple (=)
        if ($context->ASSIGN() !== null && $lhs instanceof \Context\IdExprContext) {
            $idToken = $lhs->ID()->getSymbol();
            $symbol  = $this->currentEnv->lookup($idToken->getText());

            if ($symbol !== null && $symbol->isConstant) {
                $this->addError(
                    "No se puede reasignar la constante '{$idToken->getText()}'.",
                    $idToken->getLine(),
                    $idToken->getCharPositionInLine(),
                );
            }
        }

        $this->visit($rhs);

        return null;
    }

    // ─── Manejo de Scopes ────────────────────────────────────────────────────────

    public function visitBlock(\Context\BlockContext $context): mixed
    {
        $newEnv = new Environment('block', $this->currentEnv);
        $this->currentEnv = $newEnv;

        foreach ($context->statement() as $stmt) {
            $this->visit($stmt);
        }

        $this->currentEnv = $this->currentEnv->previous;

        return null;
    }

    public function visitFuncDecl(\Context\FuncDeclContext $context): mixed
    {
        $idToken  = $context->ID()->getSymbol();
        $funcName = $idToken->getText();

        // Determinar tipo de retorno de la firma
        if ($context->typeList() !== null) {
            $retTypes = $context->typeList()->type();
            $this->currentReturnType = !empty($retTypes)
                ? $this->resolveTypeName($retTypes[0])
                : 'void';
        } else {
            $this->currentReturnType = 'void';
        }

        $funcEnv = new Environment($funcName, $this->globalEnv);

        if ($context->params() !== null) {
            foreach ($context->params()->param() as $param) {
                $paramType = $this->resolveTypeName($param->type());

                foreach ($param->idList()->ID() as $idNode) {
                    $token  = $idNode->getSymbol();
                    $symbol = new Symbol(
                        name:      $token->getText(),
                        type:      $paramType,
                        scopeName: $funcName,
                        category:  'parametro',
                        value:     null,
                        line:      $token->getLine(),
                        column:    $token->getCharPositionInLine(),
                    );

                    $this->allSymbols[] = $symbol;
                    if (!$funcEnv->declare($token->getText(), $symbol)) {
                        $this->addError(
                            "Parámetro '{$token->getText()}' ya declarado en la función '{$funcName}'.",
                            $token->getLine(),
                            $token->getCharPositionInLine(),
                        );
                    }
                }
            }
        }

        $this->currentEnv = $funcEnv;
        $this->visit($context->block());
        $this->currentEnv = $this->currentEnv->previous;

        $this->currentReturnType = null;

        return null;
    }

    public function visitIfStmt(\Context\IfStmtContext $context): mixed
    {
        $condType = $this->visit($context->expr());

        if ($condType !== 'bool' && $condType !== 'nil') {
            $ifToken = $context->IF()->getSymbol();
            $this->addError(
                "La condición de la estructura 'if' debe ser de tipo bool, se encontró '{$condType}'.",
                $ifToken->getLine(),
                $ifToken->getCharPositionInLine(),
            );
        }

        $this->visit($context->block(0));

        if ($context->ELSE() !== null) {
            $elseIfStmt = $context->ifStmt();
            if ($elseIfStmt !== null) {
                $this->visit($elseIfStmt);
            } elseif ($context->block(1) !== null) {
                $this->visit($context->block(1));
            }
        }

        return null;
    }

    // ─── Sentencia return / break / continue ─────────────────────────────────

    public function visitTransferStmt(\Context\TransferStmtContext $context): mixed
    {
        if ($context->RETURN() !== null) {
            $token = $context->RETURN()->getSymbol();

            if ($context->exprList() !== null) {
                $exprs = $context->exprList()->expr();

                if (!empty($exprs)) {
                    $returnedType = $this->visit($exprs[0]) ?? 'nil';

                    if (
                        $this->currentReturnType !== null
                        && $this->currentReturnType !== 'void'
                        && $returnedType !== 'nil'
                        && $returnedType !== $this->currentReturnType
                    ) {
                        $this->addError(
                            "Tipo de retorno incorrecto. Se esperaba '{$this->currentReturnType}' pero se obtuvo '{$returnedType}'.",
                            $token->getLine(),
                            $token->getCharPositionInLine(),
                        );
                    }
                }
            } else {
                // return sin expresión en función con tipo de retorno declarado
                if ($this->currentReturnType !== null && $this->currentReturnType !== 'void') {
                    $this->addError(
                        "La función debe retornar un valor de tipo '{$this->currentReturnType}'.",
                        $token->getLine(),
                        $token->getCharPositionInLine(),
                    );
                }
            }
        }

        return null;
    }

    // ─── Sentencia for ────────────────────────────────────────────────────────

    public function visitForStmt(\Context\ForStmtContext $context): mixed
    {
        // Create a scope for the for loop (encapsulates init variables)
        $loopEnv = new Environment('for', $this->currentEnv);
        $this->currentEnv = $loopEnv;

        if ($context->forClause() !== null) {
            $clause = $context->forClause();

            // Visita la parte de inicialización
            if ($clause->shortVarDecl() !== null) {
                $this->visit($clause->shortVarDecl());
            }
            foreach ($clause->exprStmt() as $es) {
                $this->visit($es);
            }

            // Valida que la condición central sea bool
            if ($clause->expr() !== null) {
                $condType = $this->visit($clause->expr()) ?? 'nil';
                if ($condType !== 'bool' && $condType !== 'nil') {
                    $forToken = $context->FOR()->getSymbol();
                    $this->addError(
                        "La condición del ciclo 'for' debe ser de tipo bool, se encontró '{$condType}'.",
                        $forToken->getLine(),
                        $forToken->getCharPositionInLine(),
                    );
                }
            }
        } elseif ($context->expr() !== null) {
            // Variante while: for expr { }
            $condType = $this->visit($context->expr()) ?? 'nil';
            if ($condType !== 'bool' && $condType !== 'nil') {
                $forToken = $context->FOR()->getSymbol();
                $this->addError(
                    "La condición del ciclo 'for' debe ser de tipo bool, se encontró '{$condType}'.",
                    $forToken->getLine(),
                    $forToken->getCharPositionInLine(),
                );
            }
        }
        // for sin condición (infinito): siempre válido

        $this->visit($context->block());

        $this->currentEnv = $this->currentEnv->previous;

        return null;
    }

    // ─── Verificación de Tipos en Expresiones Binarias ────────────────────────

    public function visitAddExpr(\Context\AddExprContext $context): string
    {
        $left  = $this->visit($context->expr(0));
        $right = $this->visit($context->expr(1));
        $op    = $context->PLUS() !== null ? '+' : '-';

        $result = $this->checkArithmeticType($left, $right, $op);

        if ($result === 'nil' && $left !== 'nil' && $right !== 'nil') {
            $token = $context->PLUS() !== null
                ? $context->PLUS()->getSymbol()
                : $context->MINUS()->getSymbol();

            $this->addError(
                "Operación '{$op}' inválida entre tipos '{$left}' y '{$right}'.",
                $token->getLine(),
                $token->getCharPositionInLine(),
            );
        }

        return $result;
    }

    public function visitMulExpr(\Context\MulExprContext $context): string
    {
        $left  = $this->visit($context->expr(0));
        $right = $this->visit($context->expr(1));

        if ($context->STAR() !== null) {
            $op    = '*';
            $token = $context->STAR()->getSymbol();
        } elseif ($context->SLASH() !== null) {
            $op    = '/';
            $token = $context->SLASH()->getSymbol();
        } else {
            $op    = '%';
            $token = $context->PERCENT()->getSymbol();
        }

        $result = $this->checkArithmeticType($left, $right, $op);

        if ($result === 'nil' && $left !== 'nil' && $right !== 'nil') {
            $this->addError(
                "Operación '{$op}' inválida entre tipos '{$left}' y '{$right}'.",
                $token->getLine(),
                $token->getCharPositionInLine(),
            );
        }

        return $result;
    }

    public function visitRelExpr(\Context\RelExprContext $context): string
    {
        $left  = $this->visit($context->expr(0));
        $right = $this->visit($context->expr(1));

        if ($context->LT() !== null) {
            $op    = '<';
            $token = $context->LT()->getSymbol();
        } elseif ($context->LEQ() !== null) {
            $op    = '<=';
            $token = $context->LEQ()->getSymbol();
        } elseif ($context->GT() !== null) {
            $op    = '>';
            $token = $context->GT()->getSymbol();
        } else {
            $op    = '>=';
            $token = $context->GEQ()->getSymbol();
        }

        $numeric = ['int32', 'float32'];

        if ($left === 'nil' || $right === 'nil') {
            return 'nil';
        }

        if (!in_array($left, $numeric, true) || !in_array($right, $numeric, true)) {
            $this->addError(
                "Operador relacional '{$op}' requiere operandos numéricos, se encontraron '{$left}' y '{$right}'.",
                $token->getLine(),
                $token->getCharPositionInLine(),
            );
            return 'nil';
        }

        return 'bool';
    }

    public function visitEqExpr(\Context\EqExprContext $context): string
    {
        $left  = $this->visit($context->expr(0));
        $right = $this->visit($context->expr(1));
        $op    = $context->EQ() !== null ? '==' : '!=';
        $token = $context->EQ() !== null
            ? $context->EQ()->getSymbol()
            : $context->NEQ()->getSymbol();

        if ($left === 'nil' || $right === 'nil') {
            return 'nil';
        }

        $comparable = ['int32', 'float32', 'bool', 'string', 'rune'];

        if (!in_array($left, $comparable, true) || $left !== $right) {
            $this->addError(
                "Operador '{$op}' no puede comparar tipos '{$left}' y '{$right}'.",
                $token->getLine(),
                $token->getCharPositionInLine(),
            );
            return 'nil';
        }

        return 'bool';
    }

    public function visitAndExpr(\Context\AndExprContext $context): string
    {
        $left  = $this->visit($context->expr(0));
        $right = $this->visit($context->expr(1));
        $token = $context->AND()->getSymbol();

        if ($left === 'nil' || $right === 'nil') {
            return 'nil';
        }

        if ($left !== 'bool' || $right !== 'bool') {
            $this->addError(
                "Operador '&&' requiere operandos booleanos, se encontraron '{$left}' y '{$right}'.",
                $token->getLine(),
                $token->getCharPositionInLine(),
            );
            return 'nil';
        }

        return 'bool';
    }

    public function visitOrExpr(\Context\OrExprContext $context): string
    {
        $left  = $this->visit($context->expr(0));
        $right = $this->visit($context->expr(1));
        $token = $context->OR()->getSymbol();

        if ($left === 'nil' || $right === 'nil') {
            return 'nil';
        }

        if ($left !== 'bool' || $right !== 'bool') {
            $this->addError(
                "Operador '||' requiere operandos booleanos, se encontraron '{$left}' y '{$right}'.",
                $token->getLine(),
                $token->getCharPositionInLine(),
            );
            return 'nil';
        }

        return 'bool';
    }

    public function visitTernaryExpr(\Context\TernaryExprContext $context): string
    {
        $condType = $this->visit($context->expr(0)) ?? 'nil';
        $trueType = $this->visit($context->expr(1)) ?? 'nil';
        $falseType = $this->visit($context->expr(2)) ?? 'nil';

        $token = $context->start;
        $line = $token->getLine();
        $column = $token->getCharPositionInLine();

        if ($condType !== 'nil' && $condType !== 'bool') {
            $this->addError(
                "La condición del operador ternario debe ser de tipo bool, se encontró '{$condType}'.",
                $line,
                $column,
            );
        }

        if ($trueType !== 'nil' && $falseType !== 'nil' && $trueType !== $falseType) {
            $this->addError(
                "Los tipos de las ramas del operador ternario deben coincidir, se encontraron '{$trueType}' y '{$falseType}'.",
                $line,
                $column,
            );
        }

        return $trueType !== 'nil' ? $trueType : $falseType;
    }

    // ─── Visitantes de Literales ─────────────────────────────────────────────────

    public function visitIntLit(\Context\IntLitContext $context): string
    {
        return 'int32';
    }

    public function visitFloatLit(\Context\FloatLitContext $context): string
    {
        return 'float32';
    }

    public function visitTrueLit(\Context\TrueLitContext $context): string
    {
        return 'bool';
    }

    public function visitFalseLit(\Context\FalseLitContext $context): string
    {
        return 'bool';
    }

    public function visitStringLit(\Context\StringLitContext $context): string
    {
        return 'string';
    }

    public function visitRuneLit(\Context\RuneLitContext $context): string
    {
        return 'rune';
    }

    public function visitNilLit(\Context\NilLitContext $context): string
    {
        return 'nil';
    }

    // ─── Parenthesized expression ──────────────────────────────────────────────
    public function visitParenExpr(\Context\ParenExprContext $context): string
    {
        return $this->visit($context->expr()) ?? 'nil';
    }

    // ─── Visitante de Member Access (pkg.Func) ───────────────────────────────────

    public function visitMemberExpr(\Context\MemberExprContext $context): string
    {
        $objToken = $context->expr(0) !== null
            ? $context->expr(0)
            : null;

        // fmt.Xxx no retorna valor asignable; suprimir error de paquete no declarado
        if ($objToken !== null && $objToken->getText() === 'fmt') {
            return 'nil';
        }

        return $this->visit($context->expr(0)) ?? 'nil';
    }

    // ─── Visitante de Identificadores ────────────────────────────────────────────

    public function visitIdExpr(\Context\IdExprContext $context): string
    {
        $token  = $context->ID()->getSymbol();
        $name   = $token->getText();
        $line   = $token->getLine();
        $column = $token->getCharPositionInLine();

        // 'fmt' es un paquete externo; no reportar como no declarado
        if ($name === 'fmt') {
            return 'nil';
        }

        $symbol = $this->currentEnv->lookup($name);

        if ($symbol === null) {
            $this->addError("Variable '{$name}' no declarada.", $line, $column);
            return 'nil';
        }

        // Validar ++ / --
        if ($context->INC() !== null || $context->DEC() !== null) {
            $op      = $context->INC() !== null ? '++' : '--';
            $numeric = ['int32', 'float32', 'rune'];
            if (!in_array($symbol->type, $numeric, true)) {
                $this->addError(
                    "El operador '{$op}' solo se puede aplicar a tipos numéricos, se encontró '{$symbol->type}'.",
                    $line,
                    $column,
                );
            }
        }

        return $symbol->type;
    }

    // ─── Declaración de Variable (var x type = expr) ──────────────────────────

    public function visitVarDecl(\Context\VarDeclContext $context): mixed
    {
        $declaredType = $this->resolveTypeName($context->type());
        $idNodes      = $context->idList()->ID();
        $idCount      = count($idNodes);

        $exprTypes = [];

        if ($context->exprList() !== null) {
            $exprs     = $context->exprList()->expr();
            $exprCount = count($exprs);

            if ($idCount !== $exprCount) {
                $refToken = $idNodes[0]->getSymbol();
                $this->addError(
                    "Se esperaban {$idCount} expresiones de inicialización, se encontraron {$exprCount}.",
                    $refToken->getLine(),
                    $refToken->getCharPositionInLine(),
                );
            }

            foreach ($exprs as $exprCtx) {
                $exprTypes[] = $this->visit($exprCtx);
            }
        }

        foreach ($idNodes as $i => $idNode) {
            $token  = $idNode->getSymbol();
            $name   = $token->getText();
            $line   = $token->getLine();
            $column = $token->getCharPositionInLine();

            if (isset($exprTypes[$i]) && $exprTypes[$i] !== 'nil' && $exprTypes[$i] !== $declaredType) {
                $this->addError(
                    "Tipo incompatible: se declaró '{$declaredType}' pero la expresión es '{$exprTypes[$i]}'.",
                    $line,
                    $column,
                );
            }

            $symbol = new Symbol(
                name:      $name,
                type:      $declaredType,
                scopeName: $this->currentEnv->name,
                category:  'variable',
                value:     null,
                line:      $line,
                column:    $column,
            );

            if (!$this->declareSymbol($name, $symbol)) {
                $this->addError("Identificador '{$name}' ya fue declarado en este ámbito.", $line, $column);
            }
        }

        return null;
    }

    // ─── Declaración Corta (x := expr) ───────────────────────────────────────

    public function visitShortVarDecl(\Context\ShortVarDeclContext $context): mixed
    {
        if ($this->currentEnv === $this->globalEnv) {
            $token = $context->DECL_ASSIGN()->getSymbol();
            $this->addError(
                "La declaración corta (:=) no es válida en el ámbito global.",
                $token->getLine(),
                $token->getCharPositionInLine(),
            );
            return null;
        }

        $idNodes   = $context->idList()->ID();
        $exprs     = $context->exprList()->expr();
        $idCount   = count($idNodes);
        $exprCount = count($exprs);

        // Multi-return: a, b := funcCall()
        if ($idCount > 1 && $exprCount === 1) {
            $exprType = $this->visit($exprs[0]) ?? 'nil';
            // Accept without strict type checking for multi-return
            foreach ($idNodes as $i => $idNode) {
                $token  = $idNode->getSymbol();
                $symbol = new Symbol(
                    name:      $token->getText(),
                    type:      'int32', // best guess
                    scopeName: $this->currentEnv->name,
                    category:  'variable',
                    value:     null,
                    line:      $token->getLine(),
                    column:    $token->getCharPositionInLine(),
                );
                $this->declareSymbol($token->getText(), $symbol);
            }
            return null;
        }

        if ($idCount !== $exprCount) {
            $refToken = $idNodes[0]->getSymbol();
            $this->addError(
                "Se esperaban {$idCount} expresiones, se encontraron {$exprCount}.",
                $refToken->getLine(),
                $refToken->getCharPositionInLine(),
            );
        }

        foreach ($idNodes as $i => $idNode) {
            $token  = $idNode->getSymbol();
            $name   = $token->getText();
            $line   = $token->getLine();
            $column = $token->getCharPositionInLine();

            $inferredType = isset($exprs[$i]) ? ($this->visit($exprs[$i]) ?? 'nil') : 'nil';

            $symbol = new Symbol(
                name:      $name,
                type:      $inferredType,
                scopeName: $this->currentEnv->name,
                category:  'variable',
                value:     null,
                line:      $line,
                column:    $column,
            );

            if (!$this->declareSymbol($name, $symbol)) {
                $this->addError("Identificador '{$name}' ya fue declarado en este ámbito.", $line, $column);
            }
        }

        return null;
    }

    // ─── Expresiones Unarias (!expr, -expr, *expr) ───────────────────────────

    public function visitUnaryExpr(\Context\UnaryExprContext $context): string
    {
        $innerType = $this->visit($context->expr());

        if ($innerType === null || $innerType === 'nil') {
            return 'nil';
        }

        $token  = $context->getChild(0);  // el operador es siempre el primer hijo
        $line   = 0;
        $column = 0;

        if (method_exists($token, 'getSymbol')) {
            $sym    = $token->getSymbol();
            $line   = $sym->getLine();
            $column = $sym->getCharPositionInLine();
        }

        // Negación lógica: !expr → bool
        if ($context->NOT() !== null) {
            if ($innerType !== 'bool') {
                $this->addError("El operador '!' requiere un operando booleano, se encontró '{$innerType}'.", $line, $column);
                return 'nil';
            }
            return 'bool';
        }

        // Negación aritmética: -expr → mismo tipo numérico
        if ($context->MINUS() !== null) {
            if ($innerType !== 'int32' && $innerType !== 'float32') {
                $this->addError("El operador '-' unario requiere un operando numérico, se encontró '{$innerType}'.", $line, $column);
                return 'nil';
            }
            return $innerType;
        }

        // Desreferencia: *expr → tipo base del puntero
        if ($context->STAR() !== null) {
            if (!str_starts_with($innerType, '*')) {
                $this->addError("El operador '*' requiere un puntero, se encontró '{$innerType}'.", $line, $column);
                return 'nil';
            }
            return ltrim($innerType, '*');
        }

        return 'nil';
    }

    // ─── Acceso a Arreglo: arr[i] ─────────────────────────────────────────────

    public function visitIndexExpr(\Context\IndexExprContext $context): string
    {
        $arrayType = $this->visit($context->expr(0));
        $indexType = $this->visit($context->expr(1));

        if ($arrayType === null || $arrayType === 'nil' || $indexType === null || $indexType === 'nil') {
            return 'nil';
        }

        $token  = $context->LBRACKET()->getSymbol();
        $line   = $token->getLine();
        $column = $token->getCharPositionInLine();

        if ($indexType !== 'int32') {
            $this->addError("El índice del arreglo debe ser de tipo int32, se encontró '{$indexType}'.", $line, $column);
            return 'nil';
        }

        // Auto-dereference pointer to array: *[N]type → [N]type
        if (str_starts_with($arrayType, '*')) {
            $arrayType = ltrim($arrayType, '*');
        }

        if (!str_starts_with($arrayType, '[')) {
            $this->addError("El tipo '{$arrayType}' no es un arreglo y no soporta indexación.", $line, $column);
            return 'nil';
        }

        $baseType = preg_replace('/^\[\d*\]/', '', $arrayType);

        return $baseType !== '' ? $baseType : 'nil';
    }

    // ─── Llamadas a función ───────────────────────────────────────────────────

    public function visitCallExpr(\Context\CallExprContext $context): string
    {
        $callee = $context->expr();
        $args   = $context->exprList() !== null ? $context->exprList()->expr() : [];

        // Acceso a método de paquete (fmt.Println, etc.): no valida aridad
        if ($callee instanceof \Context\MemberExprContext) {
            foreach ($args as $argExpr) {
                $this->visit($argExpr);
            }
            return 'nil';
        }

        // Llamada por identificador
        if (!($callee instanceof \Context\IdExprContext)) {
            foreach ($args as $argExpr) {
                $this->visit($argExpr);
            }
            return 'nil';
        }

        $token    = $callee->ID()->getSymbol();
        $funcName = $token->getText();
        $line     = $token->getLine();
        $column   = $token->getCharPositionInLine();

        // ── Built-in len(arreglo | string) → int32 ───────────────────────────
        if ($funcName === 'len') {
            $argType = !empty($args) ? ($this->visit($args[0]) ?? 'nil') : 'nil';

            if (str_starts_with($argType, '[') || $argType === 'string') {
                return 'int32';
            }

            if ($argType !== 'nil') {
                $this->addError(
                    "La función 'len' requiere un arreglo o string, se encontró '{$argType}'.",
                    $line,
                    $column,
                );
            }
            return 'int32';
        }

        $symbol = $this->currentEnv->lookup($funcName);

        if ($symbol === null) {
            $this->addError("Función '{$funcName}' no declarada.", $line, $column);
            return 'nil';
        }

        // Evaluar todos los argumentos
        $argTypes = [];
        foreach ($args as $argExpr) {
            $argTypes[] = $this->visit($argExpr) ?? 'nil';
        }

        // Validar aridad y tipos solo para funciones de usuario
        if ($symbol->isUserDefined) {
            $expected = $symbol->params;
            $want     = count($expected);
            $got      = count($argTypes);

            if ($got !== $want) {
                $this->addError(
                    "La función '{$funcName}' espera {$want} argumento(s), pero se enviaron {$got}.",
                    $line,
                    $column,
                );
            } else {
                foreach ($argTypes as $i => $argType) {
                    $expectedType = $expected[$i];
                    if ($argType !== 'nil' && $argType !== $expectedType) {
                        $pos = $i + 1;
                        $this->addError(
                            "Argumento {$pos} en llamada a '{$funcName}' debe ser de tipo '{$expectedType}', se encontró '{$argType}'.",
                            $line,
                            $column,
                        );
                    }
                }
            }
        }

        return $symbol->type !== 'void' ? $symbol->type : 'nil';
    }

    // ─── Sentencia switch ─────────────────────────────────────────────────────

    public function visitSwitchStmt(\Context\SwitchStmtContext $context): mixed
    {
        // Tipo de la expresión principal (bool si no hay expr)
        $switchType = 'bool';
        if ($context->expr() !== null) {
            $switchType = $this->visit($context->expr()) ?? 'nil';
        }

        foreach ($context->caseClause() as $clause) {
            // Validar que cada expresión del case coincida con el tipo del switch
            foreach ($clause->exprList()->expr() as $caseExpr) {
                $caseType = $this->visit($caseExpr) ?? 'nil';
                if ($caseType !== 'nil' && $switchType !== 'nil' && $caseType !== $switchType) {
                    $token = $clause->CASE()->getSymbol();
                    $this->addError(
                        "Tipo de case incorrecto. Se esperaba '{$switchType}' pero se encontró '{$caseType}'.",
                        $token->getLine(),
                        $token->getCharPositionInLine(),
                    );
                }
            }

            // Visitar las sentencias internas del case
            foreach ($clause->statement() as $stmt) {
                $this->visit($stmt);
            }
        }

        // Visitar el bloque default si existe
        if ($context->defaultClause() !== null) {
            foreach ($context->defaultClause()->statement() as $stmt) {
                $this->visit($stmt);
            }
        }

        return null;
    }

    // ─── Helpers ──────────────────────────────────────────────────────────────

    private function checkArithmeticType(string $left, string $right, string $op): string
    {
        if ($left === 'nil' || $right === 'nil') {
            return 'nil';
        }

        if ($op === '+' && $left === 'string' && $right === 'string') {
            return 'string';
        }

        $numeric = ['int32', 'float32'];

        if (!in_array($left, $numeric, true) || !in_array($right, $numeric, true)) {
            return 'nil';
        }

        if ($left === 'float32' || $right === 'float32') {
            return 'float32';
        }

        return 'int32';
    }

    // ─── Array Literal ───────────────────────────────────────────────────────

    public function visitArrayLitExpr(\Context\ArrayLitExprContext $context): string
    {
        $outerSize   = $context->expr() !== null ? $context->expr()->getText() : '0';
        $elementType = $context->type() !== null ? $this->resolveTypeName($context->type()) : 'nil';

        if ($context->arrayInitList() !== null) {
            $this->visit($context->arrayInitList());
        }

        return "[{$outerSize}]{$elementType}";
    }

    public function visitArrayInitList(\Context\ArrayInitListContext $context): mixed
    {
        foreach ($context->arrayInitItem() as $item) {
            $this->visit($item);
        }
        return null;
    }

    public function visitArrayInitItem(\Context\ArrayInitItemContext $context): mixed
    {
        if ($context->expr() !== null) {
            return $this->visit($context->expr());
        }
        if ($context->arrayInitList() !== null) {
            return $this->visit($context->arrayInitList());
        }
        return null;
    }

    private function resolveTypeName(\Context\TypeContext $ctx): string
    {
        if ($ctx->INT32() !== null)   return 'int32';
        if ($ctx->FLOAT32() !== null) return 'float32';
        if ($ctx->BOOL() !== null)    return 'bool';
        if ($ctx->RUNE() !== null)    return 'rune';
        if ($ctx->STRING() !== null)  return 'string';
        if ($ctx->STAR() !== null) {
            $inner = $ctx->type() !== null ? $this->resolveTypeName($ctx->type()) : 'nil';
            return "*{$inner}";
        }
        if ($ctx->LBRACKET() !== null) {
            $sizeText    = $ctx->expr() !== null ? $ctx->expr()->getText() : '';
            $elementType = $ctx->type() !== null ? $this->resolveTypeName($ctx->type()) : 'nil';
            return "[{$sizeText}]{$elementType}";
        }
        return 'nil';
    }

    private function addError(string $message, int $line, int $column): void
    {
        $this->errors[] = [
            'type'    => 'Semántico',
            'line'    => $line,
            'column'  => $column,
            'message' => $message,
        ];
    }

    /** Declare a symbol and track it in the flat all-symbols list. */
    private function declareSymbol(string $name, Symbol $symbol): bool
    {
        $ok = $this->currentEnv->declare($name, $symbol);
        if ($ok) {
            $this->allSymbols[] = $symbol;
        }
        return $ok;
    }
}
