<?php

declare(strict_types=1);

namespace App\Codegen;

final class ARM64Visitor extends \GolampiBaseVisitor
{
    private string $dataOutput  = ".section .data\nbuffer: .space 32\n";
    private string $output      = '';
    private int    $stackOffset = 0;

    /** @var array<string, int> */
    private array $varOffsets = [];
    private int   $labelCount = 0;

    /** @var array<int, array{continue: string, end: string}> */
    private array $loopStack = [];

    private string $currentFuncName  = '';
    private int    $currentFrameSize = 64;

    /** @var array<string, string>  label => texto sin comillas */
    private array $strings  = [];
    private int   $strCount = 0;

    private bool   $inFunction       = false;
    /** @var array<string, string>  id => label global (g_id) */
    private array  $globalVars       = [];
    private string $globalInitOutput = '';

    /** @var array<string, float>  label => valor float */
    private array $floats     = [];
    private int   $floatCount = 0;

    /** @var array<string, int>  varName => tamaño del arreglo */
    private array $varSizes = [];
    /** @var array<string, string>  varName => tipo ('float32', 'int32', ...) */
    private array $varTypes = [];

    public function getOutput(): string
    {
        foreach ($this->strings as $lbl => $text) {
            $this->dataOutput .= "{$lbl}: .asciz \"{$text}\"\n";
        }
        foreach ($this->floats as $lbl => $val) {
            $this->dataOutput .= "{$lbl}: .single {$val}\n";
        }
        foreach ($this->globalVars as $id => $lbl) {
            $this->dataOutput .= "{$lbl}: .xword 0\n";
        }
        return $this->dataOutput . "\n" . $this->output;
    }

    private function emit(string $instruction): void
    {
        $this->output .= $instruction . "\n";
    }

    private function getNextLabel(string $prefix): string
    {
        return '.L_' . $prefix . '_' . $this->labelCount++;
    }

    // ─── Literales de Cadena ──────────────────────────────────────────────────

    public function visitStringLit(\Context\StringLitContext $context): mixed
    {
        $raw  = $context->STRING_LIT()->getSymbol()->getText();
        $text = trim($raw, '"');
        $lbl  = '.L_str_' . $this->strCount++;

        $this->strings[$lbl] = $text;

        $this->emit("    adrp x0, {$lbl}");
        $this->emit("    add x0, x0, :lo12:{$lbl}");

        return null;
    }

    // ─── Literal de Rune ─────────────────────────────────────────────────────

    public function visitRuneLit(\Context\RuneLitContext $context): mixed
    {
        $raw   = $context->RUNE_LIT()->getSymbol()->getText(); // e.g. 'a'
        $char  = trim($raw, "'");
        $ascii = ord($char);
        $this->emit("    mov x0, #{$ascii}");
        return null;
    }

    // ─── Literal de Float ─────────────────────────────────────────────────────

    public function visitFloatLit(\Context\FloatLitContext $context): mixed
    {
        $val = $context->FLOAT_LIT()->getSymbol()->getText();
        $lbl = '.L_float_' . $this->floatCount++;
        $this->floats[$lbl] = $val;

        $this->emit("    adrp x1, {$lbl}");
        $this->emit("    add x1, x1, :lo12:{$lbl}");
        $this->emit("    ldr s0, [x1]");
        $this->emit("    fmov w0, s0");

        return null;
    }

    // ─── Raíz ─────────────────────────────────────────────────────────────────

    public function visitProgram(\Context\ProgramContext $context): mixed
    {
        $this->emit('.section .text');
        $this->emit('.align 2');
        $this->emit('.global _start');

        $childCount = $context->getChildCount();
        for ($i = 0; $i < $childCount; $i++) {
            $this->visit($context->getChild($i));
        }

        return null;
    }

    // ─── Función ───────────────────────────────────────────────────────────────

    public function visitFuncDecl(\Context\FuncDeclContext $context): mixed
    {
        $funcName = $context->ID()->getSymbol()->getText();
        $this->currentFuncName = $funcName;
        $label = $funcName === 'main' ? '_start' : $funcName;

        $this->inFunction = true;

        // ── Guardar output anterior; acumular el cuerpo en blanco ────────────
        $oldOutput         = $this->output;
        $this->output      = '';
        $this->varOffsets  = [];
        $this->stackOffset = 16;   // 16 bytes base para el par x29/x30 guardado por stp

        // Guardar parámetros desde registros x0..x7 al stack
        if ($context->params() !== null) {
            $regIndex = 0;
            foreach ($context->params()->param() as $param) {
                foreach ($param->idList()->ID() as $idNode) {
                    $paramName = $idNode->getSymbol()->getText();
                    $offset    = $this->stackOffset;
                    $this->emit("    str x{$regIndex}, [x29, #{$offset}]");
                    $this->varOffsets[$paramName] = $offset;
                    $this->stackOffset += 8;
                    $regIndex++;
                }
            }
        }

        // Visitar el cuerpo (se acumula en $this->output)
        $this->visit($context->block());

        // Epílogo para main — syscall exit(0)
        if ($funcName === 'main') {
            $this->emit('    mov x0, #0');
            $this->emit('    mov x8, #93');
            $this->emit('    svc #0');
        }

        // ── Frame size dinámico, alineado a 16 bytes ──────────────────────────
        $frameSize = (int)(ceil($this->stackOffset / 16) * 16);
        $this->currentFrameSize = $frameSize;

        // ── Construir prólogo y anteponer al cuerpo ───────────────────────────
        $prologue  = "\n{$label}:\n";
        $prologue .= "    sub sp, sp, #{$frameSize}\n";
        $prologue .= "    stp x29, x30, [sp]\n";
        $prologue .= "    mov x29, sp\n";

        $this->output = $oldOutput . $prologue
            . ($funcName === 'main' ? $this->globalInitOutput : '')
            . $this->output;

        $this->inFunction = false;

        return null;
    }

    // ─── Constante (const ID type = expr) ─────────────────────────────────────

    public function visitConstDecl(\Context\ConstDeclContext $context): mixed
    {
        $varName = $context->ID()->getSymbol()->getText();

        if ($this->inFunction) {
            $this->visitExprToX0($context->expr());

            $offset = $this->stackOffset;
            $this->emit("    str x0, [x29, #{$offset}]");
            $this->varOffsets[$varName] = $offset;
            $this->stackOffset += 8;
        } else {
            $this->globalVars[$varName] = "g_{$varName}";

            $tempOut      = $this->output;
            $this->output = '';

            $this->visitExprToX0($context->expr());
            $this->emit("    adrp x1, g_{$varName}");
            $this->emit("    add x1, x1, :lo12:g_{$varName}");
            $this->emit("    str x0, [x1]");

            $this->globalInitOutput .= $this->output;
            $this->output = $tempOut;
        }

        return null;
    }

    // ─── Declaración Corta (x := expr) ────────────────────────────────────────

    public function visitShortVarDecl(\Context\ShortVarDeclContext $context): mixed
    {
        $idNodes = $context->idList()->ID();
        $exprs   = $context->exprList()->expr();

        foreach ($idNodes as $i => $idNode) {
            $varName = $idNode->getSymbol()->getText();

            if (isset($exprs[$i])) {
                $this->visitExprToX0($exprs[$i]);
            }

            $offset = $this->stackOffset;
            $this->emit("    str x0, [x29, #{$offset}]");
            $this->varOffsets[$varName] = $offset;
            $this->stackOffset += 8;
        }

        return null;
    }

    // ─── Declaración Normal (var x type = expr) ──────────────────────────────

    public function visitVarDecl(\Context\VarDeclContext $context): mixed
    {
        $typeCtx = $context->type();
        $idNodes = $context->idList()->ID();
        $exprs   = $context->exprList() !== null ? $context->exprList()->expr() : [];

        if ($this->inFunction) {
            // ── Arreglo: var arr [N]type ──────────────────────────────────────
            if ($typeCtx->LBRACKET() !== null) {
                $sizeExpr = $typeCtx->expr();
                $size     = (int) ($sizeExpr !== null ? $sizeExpr->getText() : 0);
                $space    = $size * 8;

                foreach ($idNodes as $idNode) {
                    $varName    = $idNode->getSymbol()->getText();
                    $baseOffset = $this->stackOffset;
                    $this->varOffsets[$varName] = $baseOffset;
                    $this->varSizes[$varName]   = $size;
                    $this->stackOffset += $space;
                }

                return null;
            }

            // ── Escalar local ─────────────────────────────────────────────────
            $typeStr = $this->resolveTypeStr($typeCtx);
            foreach ($idNodes as $i => $idNode) {
                $varName = $idNode->getSymbol()->getText();
                $this->varTypes[$varName] = $typeStr;

                if (isset($exprs[$i])) {
                    $this->visitExprToX0($exprs[$i]);
                } else {
                    $this->emit('    mov x0, #0');
                }

                $offset = $this->stackOffset;
                $this->emit("    str x0, [x29, #{$offset}]");
                $this->varOffsets[$varName] = $offset;
                $this->stackOffset += 8;
            }
        } else {
            // ── Escalar global ────────────────────────────────────────────────
            foreach ($idNodes as $i => $idNode) {
                $varName = $idNode->getSymbol()->getText();
                $this->globalVars[$varName] = "g_{$varName}";

                $tempOut      = $this->output;
                $this->output = '';

                if (isset($exprs[$i])) {
                    $this->visitExprToX0($exprs[$i]);
                } else {
                    $this->emit('    mov x0, #0');
                }

                $this->emit("    adrp x1, g_{$varName}");
                $this->emit("    add x1, x1, :lo12:g_{$varName}");
                $this->emit("    str x0, [x1]");

                $this->globalInitOutput .= $this->output;
                $this->output = $tempOut;
            }
        }

        return null;
    }

    // ─── Asignación (x = expr, x += expr, ...) ───────────────────────────────

    public function visitExprStmt(\Context\ExprStmtContext $context): mixed
    {
        $exprs = $context->expr();

        // Sin operador de asignación: es una llamada a función suelta (ej. fmt.Println)
        if (count($exprs) === 1) {
            $this->visitExprToX0($exprs[0]);
            return null;
        }

        // Con operador: expr[0] es la variable destino, expr[1] es el valor
        $lhs = $exprs[0];
        $rhs = $exprs[1];

        // ── Asignación a puntero: *p = expr ──────────────────────────────────
        if ($context->ASSIGN() !== null
            && $lhs instanceof \Context\UnaryExprContext
            && $lhs->STAR() !== null
        ) {
            // 1. Evalúa RHS → x0, guarda en stack
            $this->visitExprToX0($rhs);
            $this->emit('    str x0, [sp, #-16]!');

            // 2. Evalúa la expresión del puntero (sin el *) → x0 = dirección
            $this->visitExprToX0($lhs->expr());
            $this->emit('    mov x1, x0');

            // 3. Recupera el valor a asignar
            $this->emit('    ldr x0, [sp], #16');

            // 4. Guarda en la dirección apuntada
            $this->emit('    str x0, [x1]');

            return null;
        }

        // ── Asignación a arreglo: arr[i] = expr ──────────────────────────────
        if ($context->ASSIGN() !== null && $lhs instanceof \Context\IndexExprContext) {
            $arrayExpr = $lhs->expr(0);
            $indexExpr = $lhs->expr(1);

            if ($arrayExpr instanceof \Context\IdExprContext) {
                $arrayName  = $arrayExpr->ID()->getSymbol()->getText();
                $baseOffset = $this->varOffsets[$arrayName] ?? 0;

                // 1. Evalúa RHS → x0, guarda temporalmente
                $this->visitExprToX0($rhs);
                $this->emit('    str x0, [sp, #-16]!');

                // 2. Evalúa índice → x0, mueve a x1
                $this->visitExprToX0($indexExpr);
                $this->emit('    mov x1, x0');

                // 3. Recupera valor a asignar
                $this->emit('    ldr x0, [sp], #16');

                // 4. Calcula dirección y guarda
                $this->emit('    mov x2, #8');
                $this->emit('    mul x1, x1, x2');
                $this->emit("    mov x3, #{$baseOffset}");
                $this->emit('    add x1, x3, x1');
                $this->emit('    str x0, [x29, x1]');
            }

            return null;
        }

        $this->visitExprToX0($rhs);

        if ($lhs instanceof \Context\IdExprContext) {
            $name = $lhs->ID()->getSymbol()->getText();

            if ($context->PLUS_ASSIGN() !== null) {
                if (isset($this->varOffsets[$name])) {
                    $offset = $this->varOffsets[$name];
                    $this->emit("    ldr x1, [x29, #{$offset}]");
                    $this->emit('    add x0, x1, x0');
                } elseif (isset($this->globalVars[$name])) {
                    $this->emit("    adrp x2, g_{$name}");
                    $this->emit("    add x2, x2, :lo12:g_{$name}");
                    $this->emit("    ldr x1, [x2]");
                    $this->emit('    add x0, x1, x0');
                }
            } elseif ($context->MIN_ASSIGN() !== null) {
                if (isset($this->varOffsets[$name])) {
                    $offset = $this->varOffsets[$name];
                    $this->emit("    ldr x1, [x29, #{$offset}]");
                    $this->emit('    sub x0, x1, x0');
                } elseif (isset($this->globalVars[$name])) {
                    $this->emit("    adrp x2, g_{$name}");
                    $this->emit("    add x2, x2, :lo12:g_{$name}");
                    $this->emit("    ldr x1, [x2]");
                    $this->emit('    sub x0, x1, x0');
                }
            } elseif ($context->MUL_ASSIGN() !== null) {
                if (isset($this->varOffsets[$name])) {
                    $offset = $this->varOffsets[$name];
                    $this->emit("    ldr x1, [x29, #{$offset}]");
                    $this->emit('    mul x0, x1, x0');
                } elseif (isset($this->globalVars[$name])) {
                    $this->emit("    adrp x2, g_{$name}");
                    $this->emit("    add x2, x2, :lo12:g_{$name}");
                    $this->emit("    ldr x1, [x2]");
                    $this->emit('    mul x0, x1, x0');
                }
            } elseif ($context->DIV_ASSIGN() !== null) {
                if (isset($this->varOffsets[$name])) {
                    $offset = $this->varOffsets[$name];
                    $this->emit("    ldr x1, [x29, #{$offset}]");
                    $this->emit('    sdiv x0, x1, x0');
                } elseif (isset($this->globalVars[$name])) {
                    $this->emit("    adrp x2, g_{$name}");
                    $this->emit("    add x2, x2, :lo12:g_{$name}");
                    $this->emit("    ldr x1, [x2]");
                    $this->emit('    sdiv x0, x1, x0');
                }
            }

            // Guarda el resultado en la variable destino (ASSIGN o compound)
            if (isset($this->varOffsets[$name])) {
                $offset = $this->varOffsets[$name];
                $this->emit("    str x0, [x29, #{$offset}]");
            } elseif (isset($this->globalVars[$name])) {
                $this->emit("    adrp x1, g_{$name}");
                $this->emit("    add x1, x1, :lo12:g_{$name}");
                $this->emit("    str x0, [x1]");
            }
        }

        return null;
    }

    // ─── Aritmética: Suma / Resta ─────────────────────────────────────────────

    public function visitAddExpr(\Context\AddExprContext $context): mixed
    {
        $isFloat = $this->isFloatExpr($context->expr(0))
                || $this->isFloatExpr($context->expr(1));

        $this->visitExprToX0($context->expr(0));
        $this->emit('    str x0, [sp, #-16]!');
        $this->visitExprToX0($context->expr(1));
        $this->emit('    mov x1, x0');
        $this->emit('    ldr x0, [sp], #16');

        if ($isFloat) {
            $this->emit('    // Float math');
            $this->emit('    fmov s0, w0');
            $this->emit('    fmov s1, w1');
            if ($context->PLUS() !== null) {
                $this->emit('    fadd s0, s0, s1');
            } else {
                $this->emit('    fsub s0, s0, s1');
            }
            $this->emit('    fmov w0, s0');
        } elseif ($context->PLUS() !== null) {
            $this->emit('    add x0, x0, x1');
        } else {
            $this->emit('    sub x0, x0, x1');
        }

        return null;
    }

    // ─── Aritmética: Multiplicación / División / Módulo ───────────────────────

    public function visitMulExpr(\Context\MulExprContext $context): mixed
    {
        $isFloat = $this->isFloatExpr($context->expr(0))
                || $this->isFloatExpr($context->expr(1));

        $this->visitExprToX0($context->expr(0));
        $this->emit('    str x0, [sp, #-16]!');
        $this->visitExprToX0($context->expr(1));
        $this->emit('    mov x1, x0');
        $this->emit('    ldr x0, [sp], #16');

        if ($isFloat) {
            $this->emit('    // Float math');
            $this->emit('    fmov s0, w0');
            $this->emit('    fmov s1, w1');
            if ($context->STAR() !== null) {
                $this->emit('    fmul s0, s0, s1');
            } else {
                $this->emit('    fdiv s0, s0, s1');
            }
            $this->emit('    fmov w0, s0');
        } elseif ($context->STAR() !== null) {
            $this->emit('    mul x0, x0, x1');
        } elseif ($context->SLASH() !== null) {
            $this->emit('    sdiv x0, x0, x1');
        } else {
            // Módulo: x0 = x0 - (x0 / x1) * x1
            $this->emit('    sdiv x2, x0, x1');
            $this->emit('    msub x0, x2, x1, x0');
        }

        return null;
    }

    // ─── Operadores Relacionales ──────────────────────────────────────────────

    public function visitRelExpr(\Context\RelExprContext $context): mixed
    {
        $this->visitExprToX0($context->expr(0));
        $this->emit('    str x0, [sp, #-16]!');
        $this->visitExprToX0($context->expr(1));
        $this->emit('    mov x1, x0');
        $this->emit('    ldr x0, [sp], #16');
        $this->emit('    cmp x0, x1');

        if ($context->GT() !== null) {
            $this->emit('    cset x0, gt');
        } elseif ($context->LT() !== null) {
            $this->emit('    cset x0, lt');
        } elseif ($context->GEQ() !== null) {
            $this->emit('    cset x0, ge');
        } else {
            $this->emit('    cset x0, le');
        }

        return null;
    }

    public function visitEqExpr(\Context\EqExprContext $context): mixed
    {
        $this->visitExprToX0($context->expr(0));
        $this->emit('    str x0, [sp, #-16]!');
        $this->visitExprToX0($context->expr(1));
        $this->emit('    mov x1, x0');
        $this->emit('    ldr x0, [sp], #16');
        $this->emit('    cmp x0, x1');

        if ($context->EQ() !== null) {
            $this->emit('    cset x0, eq');
        } else {
            $this->emit('    cset x0, ne');
        }

        return null;
    }

    // ─── Operadores Lógicos con Cortocircuito ────────────────────────────────

    public function visitAndExpr(\Context\AndExprContext $context): mixed
    {
        $endLbl = $this->getNextLabel('and_end');

        $this->visitExprToX0($context->expr(0));
        $this->emit('    cmp x0, #0');
        $this->emit("    b.eq {$endLbl}");   // izquierdo falso → x0=0, saltar
        $this->visitExprToX0($context->expr(1));
        $this->emit("{$endLbl}:");

        return null;
    }

    public function visitOrExpr(\Context\OrExprContext $context): mixed
    {
        $evalRightLbl = $this->getNextLabel('or_right');
        $endLbl       = $this->getNextLabel('or_end');

        $this->visitExprToX0($context->expr(0));
        $this->emit('    cmp x0, #0');
        $this->emit("    b.eq {$evalRightLbl}"); // izquierdo falso → evalúar derecho
        $this->emit('    mov x0, #1');            // izquierdo verdadero → resultado 1
        $this->emit("    b {$endLbl}");
        $this->emit("{$evalRightLbl}:");
        $this->visitExprToX0($context->expr(1));
        $this->emit("{$endLbl}:");

        return null;
    }

    // ─── Literales Booleanos ──────────────────────────────────────────────────

    public function visitTrueLit(\Context\TrueLitContext $context): mixed
    {
        $this->emit('    mov x0, #1');
        return null;
    }

    public function visitFalseLit(\Context\FalseLitContext $context): mixed
    {
        $this->emit('    mov x0, #0');
        return null;
    }

    // ─── If / Else ────────────────────────────────────────────────────────────

    public function visitIfStmt(\Context\IfStmtContext $context): mixed
    {
        $elseLabel = $this->getNextLabel('else');
        $endLabel  = $this->getNextLabel('end');

        $this->visit($context->expr());
        $this->emit('    cmp x0, #0');
        $this->emit("    b.eq {$elseLabel}");

        $this->visit($context->block(0));
        $this->emit("    b {$endLabel}");

        $this->emit("{$elseLabel}:");

        if ($context->ELSE() !== null) {
            $elseIfStmt = $context->ifStmt();
            if ($elseIfStmt !== null) {
                $this->visit($elseIfStmt);
            } elseif ($context->block(1) !== null) {
                $this->visit($context->block(1));
            }
        }

        $this->emit("{$endLabel}:");

        return null;
    }

    // ─── Switch ───────────────────────────────────────────────────────────────

    public function visitSwitchStmt(\Context\SwitchStmtContext $context): mixed
    {
        $endLbl     = $this->getNextLabel('switch_end');
        $defaultLbl = $this->getNextLabel('switch_default');
        $hasExpr    = $context->expr() !== null;

        // ── Expresión principal → x0, guardada en stack ───────────────────────
        if ($hasExpr) {
            $this->visit($context->expr());
            $this->emit('    str x0, [sp, #-16]!');
        } else {
            // switch sin expr → switch true implícito (x0 = 1)
            $this->emit('    mov x0, #1');
            $this->emit('    str x0, [sp, #-16]!');
        }

        // ── Routing: genera etiquetas y emite comparaciones ───────────────────
        $caseMeta = [];   // [['lbl' => string, 'node' => CaseClauseContext], ...]

        foreach ($context->caseClause() as $caseClause) {
            $caseBlockLbl = $this->getNextLabel('case_block');
            $caseMeta[]   = ['lbl' => $caseBlockLbl, 'node' => $caseClause];

            foreach ($caseClause->exprList()->expr() as $caseExpr) {
                $this->visitExprToX0($caseExpr);
                $this->emit('    ldr x1, [sp]');     // lee sin sacar del stack
                $this->emit('    cmp x1, x0');
                $this->emit("    b.eq {$caseBlockLbl}");
            }
        }

        // Si ningún caso coincide, salta al default o al final
        if ($context->defaultClause() !== null) {
            $this->emit("    b {$defaultLbl}");
        } else {
            $this->emit("    b {$endLbl}");
        }

        // ── Bloques de cada caso ──────────────────────────────────────────────
        foreach ($caseMeta as $meta) {
            $this->emit("{$meta['lbl']}:");
            foreach ($meta['node']->statement() as $stmt) {
                $this->visit($stmt);
            }
            $this->emit("    b {$endLbl}");   // break implícito
        }

        // ── Bloque default ────────────────────────────────────────────────────
        if ($context->defaultClause() !== null) {
            $this->emit("{$defaultLbl}:");
            foreach ($context->defaultClause()->statement() as $stmt) {
                $this->visit($stmt);
            }
            $this->emit("    b {$endLbl}");
        }

        // ── Limpieza ──────────────────────────────────────────────────────────
        $this->emit("{$endLbl}:");
        $this->emit('    add sp, sp, #16');   // siempre hay expr en stack (real o implícita)

        return null;
    }

    // ─── Ciclo For ────────────────────────────────────────────────────────────

    public function visitForStmt(\Context\ForStmtContext $context): mixed
    {
        $startLbl    = $this->getNextLabel('for_start');
        $continueLbl = $this->getNextLabel('for_continue');
        $endLbl      = $this->getNextLabel('for_end');

        $this->loopStack[] = ['continue' => $continueLbl, 'end' => $endLbl];

        $clause      = $context->forClause();
        $hasCondition = false;

        // ── Init ──────────────────────────────────────────────────────────────
        if ($clause !== null) {
            if ($clause->shortVarDecl() !== null) {
                $this->visit($clause->shortVarDecl());
            } else {
                $allExprStmts = $clause->exprStmt();
                // 2 exprStmts → [0]=init, [1]=post; 1 exprStmt → solo post
                if (count($allExprStmts) === 2) {
                    $this->visit($allExprStmts[0]);
                }
            }
        }

        // ── Etiqueta de inicio ────────────────────────────────────────────────
        $this->emit("{$startLbl}:");

        // ── Condición ─────────────────────────────────────────────────────────
        if ($clause !== null && $clause->expr() !== null) {
            $this->visit($clause->expr());
            $hasCondition = true;
        } elseif ($context->expr() !== null) {
            // for tipo while: for expr { }
            $this->visit($context->expr());
            $hasCondition = true;
        }

        if ($hasCondition) {
            $this->emit('    cmp x0, #0');
            $this->emit("    b.eq {$endLbl}");
        }

        // ── Cuerpo ────────────────────────────────────────────────────────────
        $this->visit($context->block());

        // ── Etiqueta de continue (salto del post-update) ──────────────────────
        $this->emit("{$continueLbl}:");

        // ── Post-update ───────────────────────────────────────────────────────
        if ($clause !== null) {
            $allExprStmts = $clause->exprStmt();
            $postStmt = $clause->shortVarDecl() !== null
                ? ($allExprStmts[0] ?? null)           // shortVarDecl init → post es exprStmt(0)
                : (count($allExprStmts) === 2
                    ? $allExprStmts[1]                 // 2 exprStmts → post es [1]
                    : ($allExprStmts[0] ?? null));      // 1 exprStmt → es solo el post

            if ($postStmt !== null) {
                $this->visit($postStmt);
            }
        }

        $this->emit("    b {$startLbl}");
        $this->emit("{$endLbl}:");

        array_pop($this->loopStack);

        return null;
    }

    // ─── Transfer: break / continue ───────────────────────────────────────────

    public function visitTransferStmt(\Context\TransferStmtContext $context): mixed
    {
        if ($context->BREAK() !== null) {
            $currentLoop = end($this->loopStack);
            $this->emit("    b {$currentLoop['end']}");
            return null;
        }

        if ($context->CONTINUE() !== null) {
            $currentLoop = end($this->loopStack);
            $this->emit("    b {$currentLoop['continue']}");
            return null;
        }

        if ($context->RETURN() !== null) {
            if ($context->exprList() !== null) {
                $exprs = $context->exprList()->expr();
                if (!empty($exprs)) {
                    $this->visitExprToX0($exprs[0]);
                }
            }
            // Epílogo de función (no-main): restaurar frame y retornar
            $this->emit('    ldp x29, x30, [sp]');
            $this->emit("    add sp, sp, #{$this->currentFrameSize}");
            $this->emit('    ret');
            return null;
        }

        return null;
    }

    // ─── Llamadas a función (fmt.Println) ────────────────────────────────────

    public function visitCallExpr(\Context\CallExprContext $context): mixed
    {
        $callee = $context->expr();

        // Detecta fmt.Println(expr)
        if ($callee instanceof \Context\MemberExprContext) {
            $pkg    = $callee->expr()->getText();
            $method = $callee->ID()->getSymbol()->getText();

            if ($pkg === 'fmt' && $method === 'Println') {
                $args = $context->exprList() !== null ? $context->exprList()->expr() : [];
                $arg0 = !empty($args) ? $args[0] : null;

                // Evalúa el argumento (deja resultado en x0)
                if ($arg0 !== null) {
                    $this->visitExprToX0($arg0);
                } else {
                    $this->emit('    mov x0, #0');
                }

                // ── Rama String ───────────────────────────────────────────────
                if ($arg0 instanceof \Context\StringLitContext) {
                    $loopLbl    = $this->getNextLabel('strlen_loop');
                    $doneLbl    = $this->getNextLabel('strlen_done');

                    $this->emit('    // Imprimir String');
                    $this->emit('    mov x1, x0');       // x1 = puntero base
                    $this->emit('    mov x2, #0');        // x2 = longitud

                    $this->emit($loopLbl . ':');
                    $this->emit('    ldrb w3, [x1, x2]'); // leer byte
                    $this->emit('    cmp w3, #0');         // ¿fin de cadena?
                    $this->emit('    b.eq ' . $doneLbl);
                    $this->emit('    add x2, x2, #1');
                    $this->emit('    b ' . $loopLbl);

                    $this->emit($doneLbl . ':');
                    $this->emit('    // Syscall write para el texto');
                    $this->emit('    mov x0, #1');
                    $this->emit('    mov x8, #64');
                    $this->emit('    svc #0');

                    $this->emit('    // Imprimir salto de línea explícito');
                    $this->emit('    adrp x1, buffer');
                    $this->emit('    add x1, x1, :lo12:buffer');
                    $this->emit('    mov w3, #10');        // ASCII \n
                    $this->emit('    strb w3, [x1]');
                    $this->emit('    mov x2, #1');
                    $this->emit('    mov x0, #1');
                    $this->emit('    mov x8, #64');
                    $this->emit('    svc #0');

                    return null;
                }

                // ── Rama Numérica: Algoritmo Itoa ────────────────────────────
                $itoaLoop  = $this->getNextLabel('itoa_loop');
                $itoaPrint = $this->getNextLabel('itoa_print');

                $this->emit('    // Algoritmo Itoa (Entero a ASCII)');
                $this->emit('    mov x1, x0');
                $this->emit('    adrp x2, buffer');
                $this->emit('    add x2, x2, :lo12:buffer');
                $this->emit('    add x2, x2, #30');
                $this->emit('    mov w3, #10');
                $this->emit('    strb w3, [x2]');
                $this->emit('    sub x2, x2, #1');
                $this->emit('    mov x4, #10');

                $this->emit('    cmp x1, #0');
                $this->emit('    b.ne ' . $itoaLoop);
                $this->emit('    mov w3, #48');
                $this->emit('    strb w3, [x2]');
                $this->emit('    b ' . $itoaPrint);

                $this->emit($itoaLoop . ':');
                $this->emit('    cmp x1, #0');
                $this->emit('    b.eq ' . $itoaPrint);
                $this->emit('    udiv x5, x1, x4');
                $this->emit('    msub x6, x5, x4, x1');
                $this->emit('    add x6, x6, #48');
                $this->emit('    strb w6, [x2]');
                $this->emit('    sub x2, x2, #1');
                $this->emit('    mov x1, x5');
                $this->emit('    b ' . $itoaLoop);

                $this->emit($itoaPrint . ':');
                $this->emit('    add x1, x2, #1');
                $this->emit('    adrp x3, buffer');
                $this->emit('    add x3, x3, :lo12:buffer');
                $this->emit('    add x3, x3, #31');
                $this->emit('    sub x2, x3, x1');

                $this->emit('    // Syscall write(stdout)');
                $this->emit('    mov x0, #1');
                $this->emit('    mov x8, #64');
                $this->emit('    svc #0');

                return null;
            }
        }

        // ── len(arr / string) ─────────────────────────────────────────────────
        if ($callee instanceof \Context\IdExprContext
            && $callee->ID()->getSymbol()->getText() === 'len'
        ) {
            $args = $context->exprList() !== null ? $context->exprList()->expr() : [];
            $arg0 = $args[0] ?? null;

            if ($arg0 instanceof \Context\IdExprContext) {
                $arrName = $arg0->ID()->getSymbol()->getText();
                if (isset($this->varSizes[$arrName])) {
                    $this->emit("    mov x0, #{$this->varSizes[$arrName]}");
                    return null;
                }
            }
            // Fallback: evalúa el argumento (strings u otros)
            if ($arg0 !== null) {
                $this->visitExprToX0($arg0);
            } else {
                $this->emit('    mov x0, #0');
            }
            return null;
        }

        // Llamada a función definida por el usuario
        if ($callee instanceof \Context\IdExprContext) {
            $funcName = $callee->ID()->getSymbol()->getText();
            $args     = $context->exprList() !== null ? $context->exprList()->expr() : [];
            $argc     = count($args);

            // Evalúa cada argumento en orden → push al stack temporal
            foreach ($args as $argExpr) {
                $this->visitExprToX0($argExpr);
                $this->emit('    str x0, [sp, #-16]!');
            }

            // Pop en orden inverso hacia los registros correctos (x0 = arg0, x1 = arg1, …)
            for ($i = $argc - 1; $i >= 0; $i--) {
                $this->emit("    ldr x{$i}, [sp], #16");
            }

            $this->emit("    bl {$funcName}");

            return null;
        }

        return $this->visitChildren($context);
    }

    // ─── Expresiones Unarias ──────────────────────────────────────────────────

    public function visitUnaryExpr(\Context\UnaryExprContext $context): mixed
    {
        $inner = $context->expr();

        // Negación aritmética: -expr
        if ($context->MINUS() !== null) {
            $this->visitExprToX0($inner);
            $this->emit('    neg x0, x0');
            return null;
        }

        // Negación lógica: !expr → 1 si era 0, 0 si era distinto de 0
        if ($context->NOT() !== null) {
            $this->visitExprToX0($inner);
            $this->emit('    cmp x0, #0');
            $this->emit('    cset x0, eq');
            return null;
        }

        // Desreferencia: *ptr → carga el valor en la dirección apuntada
        if ($context->STAR() !== null) {
            $this->visitExprToX0($inner);   // x0 = dirección del puntero
            $this->emit('    ldr x0, [x0]');
            return null;
        }

        // & (address-of): solo válido sobre IdExpr
        // Nota: '&' no está en la gramática actual; este bloque se activa
        // si la gramática es extendida con ese token en posición unaria.
        if ($inner instanceof \Context\IdExprContext) {
            $name = $inner->ID()->getSymbol()->getText();
            if (isset($this->varOffsets[$name])) {
                $offset = $this->varOffsets[$name];
                $this->emit("    mov x1, #{$offset}");
                $this->emit('    add x0, x29, x1');
            } else {
                $this->emit('    mov x0, #0  // unresolved address-of');
            }
        }

        return null;
    }

    // ─── Acceso a Arreglo: arr[i] ─────────────────────────────────────────────

    public function visitIndexExpr(\Context\IndexExprContext $context): mixed
    {
        $arrayExpr = $context->expr(0);
        $indexExpr = $context->expr(1);

        if (!($arrayExpr instanceof \Context\IdExprContext)) {
            $this->emit('    mov x0, #0  // unsupported array base');
            return null;
        }

        $arrayName  = $arrayExpr->ID()->getSymbol()->getText();
        $baseOffset = $this->varOffsets[$arrayName] ?? 0;

        // Evalúa el índice → x0, luego mueve a x1
        $this->visitExprToX0($indexExpr);
        $this->emit('    mov x1, x0');

        $this->emit('    mov x2, #8');
        $this->emit('    mul x1, x1, x2');
        $this->emit("    mov x3, #{$baseOffset}");
        $this->emit('    add x1, x3, x1');
        $this->emit('    ldr x0, [x29, x1]');

        return null;
    }

    // ─── Identificador con INC/DEC opcional ──────────────────────────────────

    public function visitIdExpr(\Context\IdExprContext $context): mixed
    {
        $name = $context->ID()->getSymbol()->getText();

        if (isset($this->varOffsets[$name])) {
            $offset = $this->varOffsets[$name];
            $this->emit("    ldr x0, [x29, #{$offset}]");

            if ($context->INC() !== null) {
                $this->emit('    add x0, x0, #1');
                $this->emit("    str x0, [x29, #{$offset}]");
            } elseif ($context->DEC() !== null) {
                $this->emit('    sub x0, x0, #1');
                $this->emit("    str x0, [x29, #{$offset}]");
            }
        } elseif (isset($this->globalVars[$name])) {
            $this->emit("    adrp x1, g_{$name}");
            $this->emit("    add x1, x1, :lo12:g_{$name}");
            $this->emit("    ldr x0, [x1]");

            if ($context->INC() !== null) {
                $this->emit('    add x0, x0, #1');
                $this->emit("    adrp x1, g_{$name}");
                $this->emit("    add x1, x1, :lo12:g_{$name}");
                $this->emit("    str x0, [x1]");
            } elseif ($context->DEC() !== null) {
                $this->emit('    sub x0, x0, #1');
                $this->emit("    adrp x1, g_{$name}");
                $this->emit("    add x1, x1, :lo12:g_{$name}");
                $this->emit("    str x0, [x1]");
            }
        } else {
            $this->emit("    mov x0, #0  // unresolved var {$name}");
        }

        return null;
    }

    // ─── Helpers ─────────────────────────────────────────────────────────────

    private function isFloatExpr(mixed $ctx): bool
    {
        if ($ctx instanceof \Context\FloatLitContext) {
            return true;
        }
        if ($ctx instanceof \Context\IdExprContext) {
            $name = $ctx->ID()->getSymbol()->getText();
            return ($this->varTypes[$name] ?? '') === 'float32';
        }
        return false;
    }

    private function resolveTypeStr(\Context\TypeContext $typeCtx): string
    {
        if ($typeCtx->FLOAT32() !== null) return 'float32';
        if ($typeCtx->INT32() !== null)   return 'int32';
        if ($typeCtx->BOOL() !== null)    return 'bool';
        if ($typeCtx->STRING() !== null)  return 'string';
        if ($typeCtx->RUNE() !== null)    return 'rune';
        return '';
    }

    // ─── Helper: evalúa una expresión y deja el resultado en x0 ──────────────

    private function visitExprToX0(mixed $exprCtx): void
    {
        if ($exprCtx instanceof \Context\IntLitContext) {
            $value = $exprCtx->INT_LIT()->getSymbol()->getText();
            $this->emit("    mov x0, #{$value}");
            return;
        }

        if ($exprCtx instanceof \Context\FloatLitContext) {
            // Flotantes requieren FP registers; por ahora emite un comentario marcador
            $value = $exprCtx->FLOAT_LIT()->getSymbol()->getText();
            $this->emit("    // TODO: float {$value} -> FP register");
            $this->emit('    mov x0, #0');
            return;
        }

        if ($exprCtx instanceof \Context\IdExprContext) {
            $this->visitIdExpr($exprCtx);
            return;
        }

        // Expresión compuesta (aritmética, relacional, booleana, llamadas, etc.)
        $this->visit($exprCtx);
    }
}
