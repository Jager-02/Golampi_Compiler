<?php

declare(strict_types=1);

namespace App\Codegen;

final class ARM64Visitor extends \GolampiBaseVisitor
{
    private string $output      = '';
    private int    $stackOffset = 0;

    /** @var array<string, int> varName => frame offset */
    private array $varOffsets = [];
    /** @var array<string, int[]> varName => [dim1, dim2, ...] */
    private array $varDims    = [];
    /** @var array<string, string> varName => type string */
    private array $varTypes   = [];
    /** @var array<string, int> varName => first-dimension size (for len) */
    private array $varSizes   = [];

    private int   $labelCount = 0;

    /** @var array<int, array{continue: string, end: string}> */
    private array $loopStack = [];

    private string $currentFuncName  = '';
    private int    $currentFrameSize = 64;
    private bool   $inFunction       = false;
    /** @var array<string, int> funcName => number of return values */
    private array  $funcReturnCounts = [];
    /** @var array<string, string> funcName => first return type */
    private array  $funcReturnTypes  = [];

    /** @var array<string, string> label => raw text (without quotes) */
    private array $strings  = [];
    private int   $strCount = 0;

    /** @var array<string, string> label => float value string */
    private array $floats     = [];
    private int   $floatCount = 0;

    /** @var array<string, string> varName => global label */
    private array  $globalVars       = [];
    private string $globalInitOutput = '';

    // ─────────────────────────────────────────────────────────────────────────
    // Output
    // ─────────────────────────────────────────────────────────────────────────

    public function getOutput(): string
    {
        $now = date('Y-m-d H:i:s');

        $data  = ".section .data\n";
        $data .= "buffer: .space 256\n";
        $data .= "now_buf: .space 32\n";
        $data .= ".L_str_true: .asciz \"true\"\n";
        $data .= ".L_str_false: .asciz \"false\"\n";
        $data .= ".L_str_nil: .asciz \"<nil>\"\n";
        $data .= ".L_str_space: .asciz \" \"\n";
        $data .= ".L_str_dot: .asciz \".\"\n";
        $data .= ".L_str_minus: .asciz \"-\"\n";
        $data .= ".L_str_now: .asciz \"{$now}\"\n";
        $data .= ".L_tn_int32: .asciz \"int32\"\n";
        $data .= ".L_tn_float32: .asciz \"float32\"\n";
        $data .= ".L_tn_bool: .asciz \"bool\"\n";
        $data .= ".L_tn_string: .asciz \"string\"\n";
        $data .= ".L_tn_rune: .asciz \"rune\"\n";

        foreach ($this->strings as $lbl => $text) {
            // Only escape double-quotes; the source already has proper GAS escape sequences (e.g. \n, \t)
            $escaped = str_replace('"', '\\"', $text);
            $data .= "{$lbl}: .asciz \"{$escaped}\"\n";
        }
        foreach ($this->floats as $lbl => $val) {
            $data .= "{$lbl}: .single {$val}\n";
        }
        foreach ($this->globalVars as $id => $lbl) {
            $data .= "{$lbl}: .xword 0\n";
        }

        return $data . "\n" . $this->output;
    }

    private function emit(string $line): void
    {
        $this->output .= $line . "\n";
    }

    private function getNextLabel(string $prefix): string
    {
        return '.L_' . $prefix . '_' . $this->labelCount++;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Root
    // ─────────────────────────────────────────────────────────────────────────

    public function visitProgram(\Context\ProgramContext $context): mixed
    {
        // First pass: pre-register ALL functions (handles DeclarationContext wrappers)
        for ($i = 0; $i < $context->getChildCount(); $i++) {
            $child = $context->getChild($i);
            if ($child instanceof \Context\FuncDeclContext) {
                $this->preRegisterFunc($child);
            } elseif ($child instanceof \Context\DeclarationContext) {
                $inner = $child->getChild(0);
                if ($inner instanceof \Context\FuncDeclContext) {
                    $this->preRegisterFunc($inner);
                }
            }
        }

        $this->emit('.section .text');
        $this->emit('.align 2');
        $this->emit('.global _start');

        for ($i = 0; $i < $context->getChildCount(); $i++) {
            $this->visit($context->getChild($i));
        }

        return null;
    }

    private function preRegisterFunc(\Context\FuncDeclContext $ctx): void
    {
        $name  = $ctx->ID()->getSymbol()->getText();
        $count = 1;
        $retType = 'void';

        if ($ctx->typeList() !== null) {
            $types   = $ctx->typeList()->type();
            $count   = max(1, count($types));
            $retType = !empty($types) ? $this->resolveTypeStr($types[0]) : 'void';
        }

        $this->funcReturnCounts[$name] = $count;
        $this->funcReturnTypes[$name]  = $retType;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Function Declaration
    // ─────────────────────────────────────────────────────────────────────────

    public function visitFuncDecl(\Context\FuncDeclContext $context): mixed
    {
        $funcName = $context->ID()->getSymbol()->getText();
        $this->currentFuncName = $funcName;
        $label = $funcName === 'main' ? '_start' : $funcName;

        $this->preRegisterFunc($context);
        $this->inFunction = true;

        // Use a fixed large frame so explicit-return epilogues agree with the prologue.
        // For main we still compute dynamically (no explicit return).
        $this->currentFrameSize = ($funcName === 'main') ? 64 : 512;

        $oldOutput        = $this->output;
        $this->output     = '';
        $this->varOffsets = [];
        $this->varDims    = [];
        $this->varTypes   = [];
        $this->varSizes   = [];
        $this->stackOffset = 16; // base: 16 bytes for stp x29/x30

        // Store parameters from registers x0..x7 to stack
        if ($context->params() !== null) {
            $regIndex = 0;
            foreach ($context->params()->param() as $param) {
                $pTypeCtx = $param->type();
                $pTypeStr = $this->resolveTypeStr($pTypeCtx);
                foreach ($param->idList()->ID() as $idNode) {
                    $pName  = $idNode->getSymbol()->getText();
                    $offset = $this->stackOffset;
                    $this->emit("    str x{$regIndex}, [x29, #{$offset}]");
                    $this->varOffsets[$pName] = $offset;

                    // If parameter is an array type, extract dims
                    // Arrays are always passed by address; mark as pointer for access
                    $dims = $this->extractAllDims($pTypeCtx);
                    if (!empty($dims)) {
                        $this->varDims[$pName]  = $dims;
                        $this->varSizes[$pName] = $dims[0];
                        // Register registers as pointer-to-array so indexing uses address-based access
                        $this->varTypes[$pName] = '*' . $pTypeStr;
                    } else {
                        $this->varTypes[$pName] = $pTypeStr;
                    }

                    $this->stackOffset += 8;
                    $regIndex++;
                }
            }
        }

        $this->visit($context->block());

        if ($funcName === 'main') {
            // Dynamic frame size for main (no explicit return)
            $frameSize = (int)(ceil($this->stackOffset / 16) * 16);
            if ($frameSize < 32) $frameSize = 32;
            $this->currentFrameSize = $frameSize;

            $this->emit('    mov x0, #0');
            $this->emit('    mov x8, #93');
            $this->emit('    svc #0');
        } else {
            $frameSize = 512;
            // Trailing epilogue: covers void functions that reach end without explicit return
            $this->emit('    ldp x29, x30, [sp]');
            $this->emit("    add sp, sp, #{$frameSize}");
            $this->emit('    ret');
        }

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

    // ─────────────────────────────────────────────────────────────────────────
    // Const Declaration
    // ─────────────────────────────────────────────────────────────────────────

    public function visitConstDecl(\Context\ConstDeclContext $context): mixed
    {
        $varName = $context->ID()->getSymbol()->getText();
        $typeStr = $this->resolveTypeStr($context->type());

        if ($this->inFunction) {
            $this->emitExprToX0($context->expr());
            $offset = $this->stackOffset;
            $this->emit("    str x0, [x29, #{$offset}]");
            $this->varOffsets[$varName] = $offset;
            $this->varTypes[$varName]   = $typeStr;
            $this->stackOffset += 8;
        } else {
            $this->globalVars[$varName] = "g_{$varName}";
            $tmp = $this->output; $this->output = '';
            $this->emitExprToX0($context->expr());
            $this->emit("    adrp x1, g_{$varName}");
            $this->emit("    add x1, x1, :lo12:g_{$varName}");
            $this->emit("    str x0, [x1]");
            $this->globalInitOutput .= $this->output;
            $this->output = $tmp;
        }

        return null;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Short Variable Declaration  (x := expr  or  a, b := func())
    // ─────────────────────────────────────────────────────────────────────────

    public function visitShortVarDecl(\Context\ShortVarDeclContext $context): mixed
    {
        $idNodes = $context->idList()->ID();
        $exprs   = $context->exprList()->expr();

        // Multi-return from a single function call
        if (count($idNodes) > 1 && count($exprs) === 1
            && $exprs[0] instanceof \Context\CallExprContext
        ) {
            $this->visitCallExpr($exprs[0]);
            foreach ($idNodes as $i => $idNode) {
                $vn     = $idNode->getSymbol()->getText();
                $offset = $this->stackOffset;
                $this->emit("    str x{$i}, [x29, #{$offset}]");
                $this->varOffsets[$vn] = $offset;
                $this->stackOffset += 8;
            }
            return null;
        }

        foreach ($idNodes as $i => $idNode) {
            $vn   = $idNode->getSymbol()->getText();
            $expr = $exprs[$i] ?? null;

            if ($expr instanceof \Context\ArrayLitExprContext) {
                $this->declareArrayLit($vn, $expr);
            } elseif ($expr instanceof \Context\CallExprContext) {
                // Function call may return array values packed in x0, x1, ...
                // Determine return type to know how many registers hold the result
                $calleeExpr = $expr->expr();
                $retType = 'int32';
                $retCount = 1;
                if ($calleeExpr instanceof \Context\IdExprContext) {
                    $fn       = $calleeExpr->ID()->getSymbol()->getText();
                    $retType  = $this->funcReturnTypes[$fn] ?? 'int32';
                    $retCount = $this->funcReturnCounts[$fn] ?? 1;
                }

                $this->visitCallExpr($expr);

                // Is return type an array?
                if (str_starts_with($retType, '[')) {
                    // Extract dims from return type string like [2]int32 or [2][3]int32
                    $t = $retType;
                    $dims = [];
                    while (preg_match('/^\[(\d+)\]/', $t, $m)) {
                        $dims[] = (int)$m[1];
                        $t = substr($t, strlen($m[0]));
                    }
                    $total = !empty($dims) ? (int) array_product($dims) : 1;
                    $baseOff = $this->stackOffset;
                    $this->varOffsets[$vn] = $baseOff;
                    $this->varDims[$vn]    = $dims;
                    $this->varSizes[$vn]   = $dims[0] ?? 1;
                    $this->varTypes[$vn]   = ltrim($retType, '*');  // frame-local, not pointer
                    $this->stackOffset    += $total * 8;
                    for ($ri = 0; $ri < min($total, 8); $ri++) {
                        $eo = $baseOff + $ri * 8;
                        $this->emit("    str x{$ri}, [x29, #{$eo}]");
                    }
                } else {
                    $this->varTypes[$vn] = $retType;
                    $offset = $this->stackOffset;
                    $this->emit("    str x0, [x29, #{$offset}]");
                    $this->varOffsets[$vn] = $offset;
                    $this->stackOffset += 8;
                }
            } else {
                if ($expr !== null) {
                    $this->emitExprToX0($expr);
                    $type = $this->inferType($expr);
                    $this->varTypes[$vn] = $type;
                } else {
                    $this->emit('    mov x0, #0');
                }
                $offset = $this->stackOffset;
                $this->emit("    str x0, [x29, #{$offset}]");
                $this->varOffsets[$vn] = $offset;
                $this->stackOffset += 8;
            }
        }

        return null;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Long Variable Declaration  (var x type = expr)
    // ─────────────────────────────────────────────────────────────────────────

    public function visitVarDecl(\Context\VarDeclContext $context): mixed
    {
        $typeCtx = $context->type();
        $idNodes = $context->idList()->ID();
        $exprs   = $context->exprList() !== null ? $context->exprList()->expr() : [];
        $typeStr = $this->resolveTypeStr($typeCtx);

        if ($this->inFunction) {
            // Array type
            if ($typeCtx->LBRACKET() !== null) {
                $dims          = $this->extractAllDims($typeCtx);
                $totalElements = !empty($dims) ? (int) array_product($dims) : 0;
                $space         = $totalElements * 8;

                foreach ($idNodes as $i => $idNode) {
                    $vn         = $idNode->getSymbol()->getText();
                    $baseOffset = $this->stackOffset;
                    $this->varOffsets[$vn] = $baseOffset;
                    $this->varDims[$vn]    = $dims;
                    $this->varSizes[$vn]   = $dims[0] ?? 0;
                    $this->varTypes[$vn]   = $typeStr;  // full array type for inferType
                    $this->stackOffset += $space;

                    // Zero-initialize
                    for ($e = 0; $e < $totalElements; $e++) {
                        $eo = $baseOffset + $e * 8;
                        $this->emit("    str xzr, [x29, #{$eo}]");
                    }

                    // Initialize from literal if present
                    if (isset($exprs[$i]) && $exprs[$i] instanceof \Context\ArrayLitExprContext) {
                        $this->emitArrayLitInit(
                            $exprs[$i]->arrayInitList(),
                            $baseOffset,
                            $dims,
                            0
                        );
                    }
                }

                return null;
            }

            // Pointer type
            if ($typeCtx->STAR() !== null) {
                foreach ($idNodes as $i => $idNode) {
                    $vn = $idNode->getSymbol()->getText();
                    if (isset($exprs[$i])) {
                        $this->emitExprToX0($exprs[$i]);
                    } else {
                        $this->emit('    mov x0, #0');
                    }
                    $offset = $this->stackOffset;
                    $this->emit("    str x0, [x29, #{$offset}]");
                    $this->varOffsets[$vn] = $offset;
                    $this->varTypes[$vn]   = '*' . $this->resolveTypeStr($typeCtx->type());
                    $this->stackOffset += 8;
                }
                return null;
            }

            // Scalar local
            foreach ($idNodes as $i => $idNode) {
                $vn = $idNode->getSymbol()->getText();
                $this->varTypes[$vn] = $typeStr;

                if (isset($exprs[$i])) {
                    $this->emitExprToX0($exprs[$i]);
                } else {
                    // Default values
                    if ($typeStr === 'string') {
                        $lbl = '.L_str_' . $this->strCount++;
                        $this->strings[$lbl] = '';
                        $this->emit("    adrp x0, {$lbl}");
                        $this->emit("    add x0, x0, :lo12:{$lbl}");
                    } else {
                        $this->emit('    mov x0, #0');
                    }
                }

                $offset = $this->stackOffset;
                $this->emit("    str x0, [x29, #{$offset}]");
                $this->varOffsets[$vn] = $offset;
                $this->stackOffset += 8;
            }
        } else {
            // Global scalar
            foreach ($idNodes as $i => $idNode) {
                $vn = $idNode->getSymbol()->getText();
                $this->globalVars[$vn] = "g_{$vn}";
                $tmp = $this->output; $this->output = '';

                if (isset($exprs[$i])) {
                    $this->emitExprToX0($exprs[$i]);
                } else {
                    $this->emit('    mov x0, #0');
                }
                $this->emit("    adrp x1, g_{$vn}");
                $this->emit("    add x1, x1, :lo12:g_{$vn}");
                $this->emit("    str x0, [x1]");
                $this->globalInitOutput .= $this->output;
                $this->output = $tmp;
            }
        }

        return null;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Array Literal  ([N]type{...})
    // ─────────────────────────────────────────────────────────────────────────

    public function visitArrayLitExpr(\Context\ArrayLitExprContext $context): mixed
    {
        // Called from visitExprToX0 when used as a value.
        // The actual initialization is handled by declareArrayLit / emitArrayLitInit
        // when embedded in var/shortVar decls.
        // Here we just emit a no-op and return 0.
        $this->emit('    mov x0, #0 // arrayLit as value - use declareArrayLit instead');
        return null;
    }

    /** Declare a named variable and initialize it from an array literal. */
    private function declareArrayLit(string $vn, \Context\ArrayLitExprContext $ctx): void
    {
        $outerSize = (int) $ctx->expr()->getText();
        $innerDims = $this->extractAllDims($ctx->type());
        $dims      = array_merge([$outerSize], $innerDims);

        $totalElements = (int) array_product($dims);
        $baseOffset    = $this->stackOffset;

        $this->varOffsets[$vn] = $baseOffset;
        $this->varDims[$vn]    = $dims;
        $this->varSizes[$vn]   = $dims[0];
        // Store full array type string so inferType can strip dimensions
        $innerTypeStr = $this->resolveTypeStr($ctx->type());
        $this->varTypes[$vn] = "[{$outerSize}]{$innerTypeStr}";
        $this->stackOffset    += $totalElements * 8;

        // Zero-init first
        for ($e = 0; $e < $totalElements; $e++) {
            $eo = $baseOffset + $e * 8;
            $this->emit("    str xzr, [x29, #{$eo}]");
        }

        // Then fill from init list
        if ($ctx->arrayInitList() !== null) {
            $this->emitArrayLitInit($ctx->arrayInitList(), $baseOffset, $dims, 0);
        }
    }

    /** Recursively initialize array elements from an arrayInitList context. */
    private function emitArrayLitInit(
        ?\Context\ArrayInitListContext $list,
        int $baseOffset,
        array $dims,
        int $depth
    ): void {
        if ($list === null) return;

        $stride = $this->strideForDepth($dims, $depth);
        $items  = $list->arrayInitItem();

        foreach ($items as $i => $item) {
            $elemOffset = $baseOffset + $i * $stride;

            if ($item->expr() !== null) {
                $this->emitExprToX0($item->expr());
                $this->emit("    str x0, [x29, #{$elemOffset}]");
            } else {
                // Nested LBRACE arrayInitList? RBRACE
                $this->emitArrayLitInit($item->arrayInitList(), $elemOffset, $dims, $depth + 1);
            }
        }
    }

    private function strideForDepth(array $dims, int $depth): int
    {
        $stride = 8;
        for ($i = $depth + 1; $i < count($dims); $i++) {
            $stride *= $dims[$i];
        }
        return $stride;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Assignment  (exprStmt)
    // ─────────────────────────────────────────────────────────────────────────

    public function visitExprStmt(\Context\ExprStmtContext $context): mixed
    {
        $exprs = $context->expr();

        if (count($exprs) === 1) {
            $this->emitExprToX0($exprs[0]);
            return null;
        }

        $lhs = $exprs[0];
        $rhs = $exprs[1];

        // *ptr = expr
        if ($context->ASSIGN() !== null
            && $lhs instanceof \Context\UnaryExprContext
            && $lhs->STAR() !== null
        ) {
            $this->emitExprToX0($rhs);
            $this->emit('    str x0, [sp, #-16]!');
            $this->emitExprToX0($lhs->expr());
            $this->emit('    mov x1, x0');
            $this->emit('    ldr x0, [sp], #16');
            $this->emit('    str x0, [x1]');
            return null;
        }

        // arr[i][j] = expr  (multidimensional, frame-based or pointer-based)
        if ($context->ASSIGN() !== null && $lhs instanceof \Context\IndexExprContext) {
            $this->emitExprToX0($rhs);
            $this->emit('    str x0, [sp, #-16]!');

            if ($this->isPointerArrayAccess($lhs->expr(0))) {
                // Pointer-based: compute absolute address, store directly
                $this->emitPtrAbsoluteAddr($lhs);
                $this->emit('    mov x1, x0');
                $this->emit('    ldr x0, [sp], #16');
                $this->emit('    str x0, [x1]');
            } else {
                // Frame-relative
                $this->emitArrayFrameOffset($lhs);
                $this->emit('    mov x1, x0');
                $this->emit('    ldr x0, [sp], #16');
                $this->emit('    str x0, [x29, x1]');
            }
            return null;
        }

        // Scalar assignment / compound assignment
        $this->emitExprToX0($rhs);

        if ($lhs instanceof \Context\IdExprContext) {
            $name = $lhs->ID()->getSymbol()->getText();

            $isFloatVar = ($this->varTypes[$name] ?? '') === 'float32';

            $loadOld = function () use ($name): void {
                if (isset($this->varOffsets[$name])) {
                    $this->emit("    ldr x1, [x29, #{$this->varOffsets[$name]}]");
                } elseif (isset($this->globalVars[$name])) {
                    $this->emit("    adrp x2, g_{$name}");
                    $this->emit("    add x2, x2, :lo12:g_{$name}");
                    $this->emit("    ldr x1, [x2]");
                }
            };

            if ($context->PLUS_ASSIGN() !== null) {
                $loadOld();
                if ($isFloatVar) {
                    $this->emit('    fmov s0, w0'); $this->emit('    fmov s1, w1');
                    $this->emit('    fadd s0, s1, s0'); $this->emit('    fmov w0, s0');
                } else { $this->emit('    add x0, x1, x0'); }
            } elseif ($context->MIN_ASSIGN() !== null) {
                $loadOld();
                if ($isFloatVar) {
                    $this->emit('    fmov s0, w0'); $this->emit('    fmov s1, w1');
                    $this->emit('    fsub s0, s1, s0'); $this->emit('    fmov w0, s0');
                } else { $this->emit('    sub x0, x1, x0'); }
            } elseif ($context->MUL_ASSIGN() !== null) {
                $loadOld();
                if ($isFloatVar) {
                    $this->emit('    fmov s0, w0'); $this->emit('    fmov s1, w1');
                    $this->emit('    fmul s0, s0, s1'); $this->emit('    fmov w0, s0');
                } else { $this->emit('    mul x0, x1, x0'); }
            } elseif ($context->DIV_ASSIGN() !== null) {
                $loadOld();
                if ($isFloatVar) {
                    $this->emit('    fmov s0, w0'); $this->emit('    fmov s1, w1');
                    $this->emit('    fdiv s0, s1, s0'); $this->emit('    fmov w0, s0');
                } else { $this->emit('    sdiv x0, x1, x0'); }
            }

            if (isset($this->varOffsets[$name])) {
                $this->emit("    str x0, [x29, #{$this->varOffsets[$name]}]");
            } elseif (isset($this->globalVars[$name])) {
                $this->emit("    adrp x1, g_{$name}");
                $this->emit("    add x1, x1, :lo12:g_{$name}");
                $this->emit("    str x0, [x1]");
            }
        }

        return null;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Arithmetic
    // ─────────────────────────────────────────────────────────────────────────

    public function visitAddExpr(\Context\AddExprContext $context): mixed
    {
        $isFloat = $this->isFloatCtx($context->expr(0))
                || $this->isFloatCtx($context->expr(1));

        $this->emitExprToX0($context->expr(0));
        $this->emit('    str x0, [sp, #-16]!');
        $this->emitExprToX0($context->expr(1));
        $this->emit('    mov x1, x0');
        $this->emit('    ldr x0, [sp], #16');

        if ($isFloat) {
            $leftFloat  = $this->isFloatCtx($context->expr(0));
            $rightFloat = $this->isFloatCtx($context->expr(1));
            $this->emit($leftFloat  ? '    fmov s0, w0' : '    scvtf s0, w0');
            $this->emit($rightFloat ? '    fmov s1, w1' : '    scvtf s1, w1');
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

    public function visitMulExpr(\Context\MulExprContext $context): mixed
    {
        $isFloat = $this->isFloatCtx($context->expr(0))
                || $this->isFloatCtx($context->expr(1));

        $this->emitExprToX0($context->expr(0));
        $this->emit('    str x0, [sp, #-16]!');
        $this->emitExprToX0($context->expr(1));
        $this->emit('    mov x1, x0');
        $this->emit('    ldr x0, [sp], #16');

        if ($isFloat) {
            $leftFloat  = $this->isFloatCtx($context->expr(0));
            $rightFloat = $this->isFloatCtx($context->expr(1));
            $this->emit($leftFloat  ? '    fmov s0, w0' : '    scvtf s0, w0');
            $this->emit($rightFloat ? '    fmov s1, w1' : '    scvtf s1, w1');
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
            $this->emit('    sdiv x2, x0, x1');
            $this->emit('    msub x0, x2, x1, x0');
        }

        return null;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Relational / Equality
    // ─────────────────────────────────────────────────────────────────────────

    public function visitRelExpr(\Context\RelExprContext $context): mixed
    {
        $isFloat = $this->isFloatCtx($context->expr(0))
                || $this->isFloatCtx($context->expr(1));

        $this->emitExprToX0($context->expr(0));
        $this->emit('    str x0, [sp, #-16]!');
        $this->emitExprToX0($context->expr(1));
        $this->emit('    mov x1, x0');
        $this->emit('    ldr x0, [sp], #16');

        if ($isFloat) {
            $leftFloat  = $this->isFloatCtx($context->expr(0));
            $rightFloat = $this->isFloatCtx($context->expr(1));
            $this->emit($leftFloat  ? '    fmov s0, w0' : '    scvtf s0, w0');
            $this->emit($rightFloat ? '    fmov s1, w1' : '    scvtf s1, w1');
            $this->emit('    fcmp s0, s1');
        } else {
            $this->emit('    cmp x0, x1');
        }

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
        $isFloat = $this->isFloatCtx($context->expr(0))
                || $this->isFloatCtx($context->expr(1));

        $this->emitExprToX0($context->expr(0));
        $this->emit('    str x0, [sp, #-16]!');
        $this->emitExprToX0($context->expr(1));
        $this->emit('    mov x1, x0');
        $this->emit('    ldr x0, [sp], #16');

        if ($isFloat) {
            $leftFloat  = $this->isFloatCtx($context->expr(0));
            $rightFloat = $this->isFloatCtx($context->expr(1));
            $this->emit($leftFloat  ? '    fmov s0, w0' : '    scvtf s0, w0');
            $this->emit($rightFloat ? '    fmov s1, w1' : '    scvtf s1, w1');
            $this->emit('    fcmp s0, s1');
        } else {
            $this->emit('    cmp x0, x1');
        }

        if ($context->EQ() !== null) {
            $this->emit('    cset x0, eq');
        } else {
            $this->emit('    cset x0, ne');
        }

        return null;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Logical with short-circuit
    // ─────────────────────────────────────────────────────────────────────────

    public function visitAndExpr(\Context\AndExprContext $context): mixed
    {
        $endLbl = $this->getNextLabel('and_end');
        $this->emitExprToX0($context->expr(0));
        $this->emit('    cmp x0, #0');
        $this->emit("    b.eq {$endLbl}");
        $this->emitExprToX0($context->expr(1));
        $this->emit("{$endLbl}:");
        return null;
    }

    public function visitOrExpr(\Context\OrExprContext $context): mixed
    {
        $rightLbl = $this->getNextLabel('or_right');
        $endLbl   = $this->getNextLabel('or_end');
        $this->emitExprToX0($context->expr(0));
        $this->emit('    cmp x0, #0');
        $this->emit("    b.eq {$rightLbl}");
        $this->emit('    mov x0, #1');
        $this->emit("    b {$endLbl}");
        $this->emit("{$rightLbl}:");
        $this->emitExprToX0($context->expr(1));
        $this->emit("{$endLbl}:");
        return null;
    }

    public function visitTernaryExpr(\Context\TernaryExprContext $context): mixed
    {
        $elseLabel = $this->getNextLabel('else');
        $endLabel  = $this->getNextLabel('endif');

        $this->emitExprToX0($context->expr(0));
        $this->emit('    cmp x0, #0');
        $this->emit("    b.eq {$elseLabel}");
        
        $this->emitExprToX0($context->expr(1));
        $this->emit("    b {$endLabel}");

        $this->emit("{$elseLabel}:");
        $this->emitExprToX0($context->expr(2));

        $this->emit("{$endLabel}:");
        return null;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Boolean Literals
    // ─────────────────────────────────────────────────────────────────────────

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

    // ─────────────────────────────────────────────────────────────────────────
    // Control Flow
    // ─────────────────────────────────────────────────────────────────────────

    public function visitIfStmt(\Context\IfStmtContext $context): mixed
    {
        $elseLabel = $this->getNextLabel('else');
        $endLabel  = $this->getNextLabel('endif');

        $this->emitExprToX0($context->expr());
        $this->emit('    cmp x0, #0');
        $this->emit("    b.eq {$elseLabel}");

        $this->visit($context->block(0));
        $this->emit("    b {$endLabel}");
        $this->emit("{$elseLabel}:");

        if ($context->ELSE() !== null) {
            $elseIf = $context->ifStmt();
            if ($elseIf !== null) {
                $this->visit($elseIf);
            } elseif ($context->block(1) !== null) {
                $this->visit($context->block(1));
            }
        }

        $this->emit("{$endLabel}:");
        return null;
    }

    public function visitSwitchStmt(\Context\SwitchStmtContext $context): mixed
    {
        $endLbl     = $this->getNextLabel('sw_end');
        $defaultLbl = $this->getNextLabel('sw_def');

        if ($context->expr() !== null) {
            $this->emitExprToX0($context->expr());
        } else {
            $this->emit('    mov x0, #1');
        }
        $this->emit('    str x0, [sp, #-16]!');

        $caseMeta = [];
        foreach ($context->caseClause() as $cc) {
            $lbl          = $this->getNextLabel('case');
            $caseMeta[]   = ['lbl' => $lbl, 'node' => $cc];
            foreach ($cc->exprList()->expr() as $ce) {
                $this->emitExprToX0($ce);
                $this->emit('    ldr x1, [sp]');
                $this->emit('    cmp x1, x0');
                $this->emit("    b.eq {$lbl}");
            }
        }

        if ($context->defaultClause() !== null) {
            $this->emit("    b {$defaultLbl}");
        } else {
            $this->emit("    b {$endLbl}");
        }

        foreach ($caseMeta as $meta) {
            $this->emit("{$meta['lbl']}:");
            foreach ($meta['node']->statement() as $s) $this->visit($s);
            $this->emit("    b {$endLbl}");
        }

        if ($context->defaultClause() !== null) {
            $this->emit("{$defaultLbl}:");
            foreach ($context->defaultClause()->statement() as $s) $this->visit($s);
            $this->emit("    b {$endLbl}");
        }

        $this->emit("{$endLbl}:");
        $this->emit('    add sp, sp, #16');
        return null;
    }

    public function visitForStmt(\Context\ForStmtContext $context): mixed
    {
        $startLbl    = $this->getNextLabel('for_s');
        $continueLbl = $this->getNextLabel('for_c');
        $endLbl      = $this->getNextLabel('for_e');

        $this->loopStack[] = ['continue' => $continueLbl, 'end' => $endLbl];

        $clause = $context->forClause();

        // Init
        if ($clause !== null) {
            if ($clause->shortVarDecl() !== null) {
                $this->visit($clause->shortVarDecl());
            } else {
                $allStmts = $clause->exprStmt();
                if (count($allStmts) === 2) $this->visit($allStmts[0]);
            }
        }

        $this->emit("{$startLbl}:");

        // Condition
        $hasCond = false;
        if ($clause !== null && $clause->expr() !== null) {
            $this->emitExprToX0($clause->expr());
            $hasCond = true;
        } elseif ($context->expr() !== null) {
            $this->emitExprToX0($context->expr());
            $hasCond = true;
        }
        if ($hasCond) {
            $this->emit('    cmp x0, #0');
            $this->emit("    b.eq {$endLbl}");
        }

        $this->visit($context->block());
        $this->emit("{$continueLbl}:");

        // Post-update
        if ($clause !== null) {
            $allStmts = $clause->exprStmt();
            $postStmt = null;
            if ($clause->shortVarDecl() !== null) {
                $postStmt = $allStmts[0] ?? null;
            } elseif (count($allStmts) === 2) {
                $postStmt = $allStmts[1];
            } elseif (count($allStmts) === 1) {
                $postStmt = $allStmts[0];
            }
            if ($postStmt !== null) $this->visit($postStmt);
        }

        $this->emit("    b {$startLbl}");
        $this->emit("{$endLbl}:");
        array_pop($this->loopStack);
        return null;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Transfer Statements (return / break / continue)
    // ─────────────────────────────────────────────────────────────────────────

    public function visitTransferStmt(\Context\TransferStmtContext $context): mixed
    {
        if ($context->BREAK() !== null) {
            $loop = end($this->loopStack);
            if ($loop !== false) $this->emit("    b {$loop['end']}");
            return null;
        }

        if ($context->CONTINUE() !== null) {
            $loop = end($this->loopStack);
            if ($loop !== false) $this->emit("    b {$loop['continue']}");
            return null;
        }

        if ($context->RETURN() !== null) {
            if ($context->exprList() !== null) {
                $exprs = $context->exprList()->expr();
                $cnt   = count($exprs);

                if ($cnt === 1) {
                    $e = $exprs[0];
                    // Special: returning an array var → pack elements into x0, x1, ...
                    if ($e instanceof \Context\IdExprContext) {
                        $rn = $e->ID()->getSymbol()->getText();
                        if (!empty($this->varDims[$rn])) {
                            $baseOff = $this->varOffsets[$rn] ?? 0;
                            $total   = (int) array_product($this->varDims[$rn]);
                            for ($ri = 0; $ri < min($total, 8); $ri++) {
                                $eo = $baseOff + $ri * 8;
                                $this->emit("    ldr x{$ri}, [x29, #{$eo}]");
                            }
                        } else {
                            $this->emitExprToX0($e);
                        }
                    } else {
                        $this->emitExprToX0($e);
                    }
                } elseif ($cnt > 1) {
                    foreach ($exprs as $e) {
                        $this->emitExprToX0($e);
                        $this->emit('    str x0, [sp, #-16]!');
                    }
                    for ($i = $cnt - 1; $i >= 0; $i--) {
                        $this->emit("    ldr x{$i}, [sp], #16");
                    }
                }
            }
            $this->emit('    ldp x29, x30, [sp]');
            $this->emit("    add sp, sp, #{$this->currentFrameSize}");
            $this->emit('    ret');
        }

        return null;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Function Calls  (fmt.Println, len, now, substr, typeOf, user functions)
    // ─────────────────────────────────────────────────────────────────────────

    public function visitCallExpr(\Context\CallExprContext $context): mixed
    {
        $callee = $context->expr();
        $args   = $context->exprList() !== null ? $context->exprList()->expr() : [];

        // ── fmt.Println ──────────────────────────────────────────────────────
        if ($callee instanceof \Context\MemberExprContext) {
            $pkg    = $callee->expr()->getText();
            $method = $callee->ID()->getSymbol()->getText();

            if ($pkg === 'fmt' && $method === 'Println') {
                $this->emitPrintlnArgs($args);
                $this->emitPrintNewline();
                return null;
            }
        }

        if ($callee instanceof \Context\IdExprContext) {
            $funcName = $callee->ID()->getSymbol()->getText();

            // ── len(x) ──────────────────────────────────────────────────────
            if ($funcName === 'len') {
                $arg = $args[0] ?? null;
                if ($arg instanceof \Context\IdExprContext) {
                    $vn = $arg->ID()->getSymbol()->getText();
                    if (isset($this->varSizes[$vn])) {
                        $this->emit("    mov x0, #{$this->varSizes[$vn]}");
                        return null;
                    }
                    // String variable: compute strlen at runtime
                    $this->emitExprToX0($arg);
                    $this->emitStrlen();
                    return null;
                }
                if ($arg instanceof \Context\StringLitContext) {
                    $raw  = $arg->STRING_LIT()->getSymbol()->getText();
                    $text = trim($raw, '"');
                    $this->emit("    mov x0, #" . strlen($text));
                    return null;
                }
                if ($arg !== null) {
                    $this->emitExprToX0($arg);
                    $this->emitStrlen();
                }
                return null;
            }

            // ── now() ────────────────────────────────────────────────────────
            if ($funcName === 'now') {
                $this->emit("    adrp x0, .L_str_now");
                $this->emit("    add x0, x0, :lo12:.L_str_now");
                return null;
            }

            // ── substr(s, start, len) ────────────────────────────────────────
            if ($funcName === 'substr') {
                $this->emitSubstr($args);
                return null;
            }

            // ── typeOf(expr) ─────────────────────────────────────────────────
            if ($funcName === 'typeOf') {
                $arg = $args[0] ?? null;
                $type = $arg !== null ? $this->inferType($arg) : 'int32';
                $lbl = match ($type) {
                    'float32' => '.L_tn_float32',
                    'bool'    => '.L_tn_bool',
                    'string'  => '.L_tn_string',
                    'rune'    => '.L_tn_rune',
                    default   => '.L_tn_int32',
                };
                $this->emit("    adrp x0, {$lbl}");
                $this->emit("    add x0, x0, :lo12:{$lbl}");
                return null;
            }

            // ── User-defined function ────────────────────────────────────────
            $argc = count($args);
            foreach ($args as $argExpr) {
                // Arrays are passed by address, not by value
                if ($argExpr instanceof \Context\IdExprContext) {
                    $aName = $argExpr->ID()->getSymbol()->getText();
                    if (!empty($this->varDims[$aName])) {
                        $aOff = $this->varOffsets[$aName] ?? 0;
                        $this->emit("    add x0, x29, #{$aOff}");
                        $this->emit('    str x0, [sp, #-16]!');
                        continue;
                    }
                }
                $this->emitExprToX0($argExpr);
                $this->emit('    str x0, [sp, #-16]!');
            }
            for ($i = $argc - 1; $i >= 0; $i--) {
                $this->emit("    ldr x{$i}, [sp], #16");
            }
            $this->emit("    bl {$funcName}");
            return null;
        }

        return $this->visitChildren($context);
    }

    // ─────────────────────────────────────────────────────────────────────────
    public function visitParenExpr(\Context\ParenExprContext $context): mixed
    {
        $this->emitExprToX0($context->expr());
        return null;
    }

    // Unary Expressions
    // ─────────────────────────────────────────────────────────────────────────

    public function visitUnaryExpr(\Context\UnaryExprContext $context): mixed
    {
        $inner = $context->expr();

        if ($context->MINUS() !== null) {
            $this->emitExprToX0($inner);
            if ($this->isFloatCtx($inner)) {
                $this->emit('    fmov s0, w0');  // inner is always float (fmov correct)
                $this->emit('    fneg s0, s0');
                $this->emit('    fmov w0, s0');
            } else {
                $this->emit('    neg x0, x0');
            }
            return null;
        }

        if ($context->NOT() !== null) {
            $this->emitExprToX0($inner);
            $this->emit('    cmp x0, #0');
            $this->emit('    cset x0, eq');
            return null;
        }

        if ($context->STAR() !== null) {
            // Dereference pointer
            $this->emitExprToX0($inner);
            $this->emit('    ldr x0, [x0]');
            return null;
        }

        if ($context->AMP() !== null) {
            // Address-of
            if ($inner instanceof \Context\IdExprContext) {
                $name = $inner->ID()->getSymbol()->getText();
                if (isset($this->varOffsets[$name])) {
                    $offset = $this->varOffsets[$name];
                    $this->emit("    add x0, x29, #{$offset}");
                } elseif (isset($this->globalVars[$name])) {
                    $this->emit("    adrp x0, g_{$name}");
                    $this->emit("    add x0, x0, :lo12:g_{$name}");
                } else {
                    $this->emit('    mov x0, #0');
                }
            } else {
                $this->emitExprToX0($inner);
            }
            return null;
        }

        return null;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Array Subscript  arr[i] / arr[i][j]  (frame-based and pointer-based)
    // ─────────────────────────────────────────────────────────────────────────

    public function visitIndexExpr(\Context\IndexExprContext $context): mixed
    {
        if ($this->isPointerArrayAccess($context->expr(0))) {
            // Pointer-based access: compute absolute address, load
            $this->emitPtrAbsoluteAddr($context);
            $this->emit('    ldr x0, [x0]');
        } else {
            // Frame-relative access
            $this->emitArrayFrameOffset($context);
            $this->emit('    ldr x0, [x29, x0]');
        }
        return null;
    }

    /** Returns true when the root variable is a pointer type (*[N]T). */
    private function isPointerArrayAccess(mixed $expr): bool
    {
        $root = $this->getRootVarName($expr);
        if ($root === null) return false;
        $type = $this->varTypes[$root] ?? '';
        return str_starts_with($type, '*');
    }

    private function getRootVarName(mixed $expr): ?string
    {
        if ($expr instanceof \Context\IdExprContext) {
            return $expr->ID()->getSymbol()->getText();
        }
        if ($expr instanceof \Context\IndexExprContext) {
            return $this->getRootVarName($expr->expr(0));
        }
        return null;
    }

    /**
     * Emit code that leaves the ABSOLUTE address of arr[i] (or arr[i][j])
     * in x0, for pointer-based array parameters.
     */
    private function emitPtrAbsoluteAddr(mixed $expr): void
    {
        if ($expr instanceof \Context\IdExprContext) {
            // This is the root pointer variable — load its value (address of array)
            $name   = $expr->ID()->getSymbol()->getText();
            $offset = $this->varOffsets[$name] ?? 0;
            $this->emit("    ldr x0, [x29, #{$offset}]");
            return;
        }

        if ($expr instanceof \Context\IndexExprContext) {
            $base  = $expr->expr(0);
            $index = $expr->expr(1);
            $stride = $this->getPtrStride($base);

            // Compute base absolute address
            $this->emitPtrAbsoluteAddr($base);
            $this->emit('    str x0, [sp, #-16]!');

            // Compute index * stride
            $this->emitExprToX0($index);
            $this->emit("    mov x1, #{$stride}");
            $this->emit('    mul x0, x0, x1');

            $this->emit('    ldr x1, [sp], #16');
            $this->emit('    add x0, x1, x0');
            return;
        }

        $this->emit('    mov x0, #0');
    }

    /** Byte stride for pointer-based indexing at each level. */
    private function getPtrStride(mixed $expr): int
    {
        $root = $this->getRootVarName($expr);
        if ($root === null) return 8;

        // Strip leading '*' to get the pointed-to type  e.g. *[5]int32 → [5]int32
        $type = ltrim($this->varTypes[$root] ?? '', '*');
        // Parse all dimensions from type string like [5]int32 or [2][3]int32
        $dims = [];
        while (preg_match('/^\[(\d+)\]/', $type, $m)) {
            $dims[] = (int)$m[1];
            $type   = substr($type, strlen($m[0]));
        }

        // Count how many levels of indexing are above us
        $depth = $this->indexDepth($expr);

        // stride = product of dims[$depth+1] * ... * 8
        $stride = 8;
        for ($i = $depth + 1; $i < count($dims); $i++) {
            $stride *= $dims[$i];
        }
        return $stride;
    }

    /** How many times a pointer has already been subscripted (0 = root). */
    private function indexDepth(mixed $expr): int
    {
        if ($expr instanceof \Context\IdExprContext) return 0;
        if ($expr instanceof \Context\IndexExprContext) {
            return 1 + $this->indexDepth($expr->expr(0));
        }
        return 0;
    }

    /**
     * Computes the FRAME offset (integer) for frame-based array indexing.
     * Result is left in x0.
     */
    private function emitArrayFrameOffset(mixed $expr): void
    {
        if ($expr instanceof \Context\IdExprContext) {
            $name   = $expr->ID()->getSymbol()->getText();
            $offset = $this->varOffsets[$name] ?? 0;
            $this->emit("    mov x0, #{$offset}");
            return;
        }

        if ($expr instanceof \Context\IndexExprContext) {
            $base  = $expr->expr(0);
            $index = $expr->expr(1);

            $stride = $this->getIndexStride($base);

            $this->emitArrayFrameOffset($base);
            $this->emit('    str x0, [sp, #-16]!');

            $this->emitExprToX0($index);
            $this->emit("    mov x1, #{$stride}");
            $this->emit('    mul x0, x0, x1');

            $this->emit('    ldr x1, [sp], #16');
            $this->emit('    add x0, x1, x0');
            return;
        }

        $this->emit('    mov x0, #0');
    }

    private function getIndexStride(mixed $arrayExpr): int
    {
        if ($arrayExpr instanceof \Context\IdExprContext) {
            $name   = $arrayExpr->ID()->getSymbol()->getText();
            $dims   = $this->varDims[$name] ?? [];
            $stride = 8;
            for ($i = 1; $i < count($dims); $i++) $stride *= $dims[$i];
            return $stride;
        }
        if ($arrayExpr instanceof \Context\IndexExprContext) {
            $inner = $arrayExpr->expr(0);
            if ($inner instanceof \Context\IdExprContext) {
                $name   = $inner->ID()->getSymbol()->getText();
                $dims   = $this->varDims[$name] ?? [];
                $stride = 8;
                for ($i = 2; $i < count($dims); $i++) $stride *= $dims[$i];
                return $stride;
            }
        }
        return 8;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Identifier (load variable, apply ++/--)
    // ─────────────────────────────────────────────────────────────────────────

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
            $this->emit("    mov x0, #0");
        }

        return null;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Literals
    // ─────────────────────────────────────────────────────────────────────────

    public function visitStringLit(\Context\StringLitContext $context): mixed
    {
        $raw  = $context->STRING_LIT()->getSymbol()->getText();
        $text = substr($raw, 1, strlen($raw) - 2); // strip outer quotes
        $lbl  = '.L_str_' . $this->strCount++;
        $this->strings[$lbl] = $text;
        $this->emit("    adrp x0, {$lbl}");
        $this->emit("    add x0, x0, :lo12:{$lbl}");
        return null;
    }

    public function visitRuneLit(\Context\RuneLitContext $context): mixed
    {
        $raw   = $context->RUNE_LIT()->getSymbol()->getText();
        $char  = substr($raw, 1, strlen($raw) - 2);
        $ascii = ord($char);
        $this->emit("    mov x0, #{$ascii}");
        return null;
    }

    public function visitFloatLit(\Context\FloatLitContext $context): mixed
    {
        $val = $context->FLOAT_LIT()->getSymbol()->getText();
        $lbl = '.L_f_' . $this->floatCount++;
        $this->floats[$lbl] = (string) floatval($val);
        $this->emit("    adrp x1, {$lbl}");
        $this->emit("    add x1, x1, :lo12:{$lbl}");
        $this->emit("    ldr s0, [x1]");
        $this->emit("    fmov w0, s0");
        return null;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // fmt.Println helpers
    // ─────────────────────────────────────────────────────────────────────────

    private function emitPrintlnArgs(array $args): void
    {
        $n = count($args);
        foreach ($args as $i => $arg) {
            $this->emitExprToX0($arg);
            $type = $this->inferType($arg);
            $this->emitPrintValue($type);
            if ($i < $n - 1) {
                $this->emitPrintSpace();
            }
        }
        if ($n === 0) {
            // Empty Println — just newline is appended by caller
        }
    }

    private function emitPrintValue(string $type): void
    {
        switch ($type) {
            case 'string':
                $this->emitPrintString();
                break;
            case 'bool':
                $this->emitPrintBool();
                break;
            case 'float32':
                $this->emitPrintFloat();
                break;
            case 'nil':
                // Print "<nil>"
                $this->emit('    adrp x0, .L_str_nil');
                $this->emit('    add x0, x0, :lo12:.L_str_nil');
                $this->emitPrintString();
                break;
            default:
                // int32, rune, or unknown → print as signed integer
                $this->emitPrintInt();
                break;
        }
    }

    /** Print string: x0 = pointer to null-terminated string */
    private function emitPrintString(): void
    {
        $loopLbl = $this->getNextLabel('ps_loop');
        $doneLbl = $this->getNextLabel('ps_done');

        $this->emit('    mov x1, x0');
        $this->emit('    mov x2, #0');
        $this->emit("{$loopLbl}:");
        $this->emit('    ldrb w3, [x1, x2]');
        $this->emit('    cmp w3, #0');
        $this->emit("    b.eq {$doneLbl}");
        $this->emit('    add x2, x2, #1');
        $this->emit("    b {$loopLbl}");
        $this->emit("{$doneLbl}:");
        // syscall write(1, x1, x2)
        $this->emit('    mov x0, #1');
        $this->emit('    mov x8, #64');
        $this->emit('    svc #0');
    }

    /**
     * Print signed integer: x0 = value.
     * Uses buffer[0..20]. Builds digits right-to-left from buffer+19.
     */
    private function emitPrintInt(): void
    {
        $absLbl  = $this->getNextLabel('pi_abs');
        $loopLbl = $this->getNextLabel('pi_loop');
        $prtLbl  = $this->getNextLabel('pi_prt');
        $negLbl  = $this->getNextLabel('pi_neg');

        // x0 = original signed value (saved for sign check)
        $this->emit('    str x0, [sp, #-16]!');     // save original

        // Work with absolute value in x1
        $this->emit('    mov x1, x0');
        $this->emit('    cmp x1, #0');
        $this->emit("    b.ge {$absLbl}");
        $this->emit('    neg x1, x1');
        $this->emit("{$absLbl}:");

        // Pointer: start at buffer+19, build digits right-to-left
        $this->emit('    adrp x2, buffer');
        $this->emit('    add x2, x2, :lo12:buffer');
        $this->emit('    add x2, x2, #19');         // x2 = buffer+19 (write position)
        $this->emit('    mov x4, #10');

        // Handle zero specially
        $this->emit('    cmp x1, #0');
        $this->emit("    b.ne {$loopLbl}");
        $this->emit('    mov w3, #48');
        $this->emit('    strb w3, [x2]');
        $this->emit('    sub x2, x2, #1');
        $this->emit("    b {$prtLbl}");

        $this->emit("{$loopLbl}:");
        $this->emit('    cmp x1, #0');
        $this->emit("    b.eq {$prtLbl}");
        $this->emit('    sdiv x5, x1, x4');
        $this->emit('    msub x6, x5, x4, x1');
        $this->emit('    add x6, x6, #48');
        $this->emit('    strb w6, [x2]');
        $this->emit('    sub x2, x2, #1');
        $this->emit('    mov x1, x5');
        $this->emit("    b {$loopLbl}");

        $this->emit("{$prtLbl}:");
        // If negative, prepend '-'
        $this->emit('    ldr x0, [sp], #16');       // restore original
        $this->emit('    cmp x0, #0');
        $this->emit("    b.ge {$negLbl}");
        $this->emit('    mov w3, #45');
        $this->emit('    strb w3, [x2]');
        $this->emit('    sub x2, x2, #1');
        $this->emit("{$negLbl}:");

        // x1 = start pointer (x2+1), x2 = length = buffer+19 - x2
        $this->emit('    add x1, x2, #1');          // start of number
        $this->emit('    adrp x3, buffer');
        $this->emit('    add x3, x3, :lo12:buffer');
        $this->emit('    add x3, x3, #20');         // one-past-end = buffer+20
        $this->emit('    sub x2, x3, x1');          // length

        $this->emit('    mov x0, #1');
        $this->emit('    mov x8, #64');
        $this->emit('    svc #0');
    }

    /** Print bool: x0 = 0 (false) or non-zero (true) */
    private function emitPrintBool(): void
    {
        $trueLbl = $this->getNextLabel('pb_t');
        $endLbl  = $this->getNextLabel('pb_e');

        $this->emit('    cmp x0, #0');
        $this->emit("    b.ne {$trueLbl}");
        $this->emit('    adrp x0, .L_str_false');
        $this->emit('    add x0, x0, :lo12:.L_str_false');
        $this->emit("    b {$endLbl}");
        $this->emit("{$trueLbl}:");
        $this->emit('    adrp x0, .L_str_true');
        $this->emit('    add x0, x0, :lo12:.L_str_true');
        $this->emit("{$endLbl}:");
        $this->emitPrintString();
    }

    /** Print float32: x0 = IEEE 754 bits of float32 */
    private function emitPrintFloat(): void
    {
        // We use buffer[60..68] for the 7-digit fractional string.
        // buffer[0..50] is used by emitPrintInt for integer part.
        $posLbl   = $this->getNextLabel('pf_pos');
        $buildLbl = $this->getNextLabel('pf_bld');
        $stripLbl = $this->getNextLabel('pf_stp');
        $prtLbl   = $this->getNextLabel('pf_prt');

        $this->emit('    fmov s0, w0');
        // Save w0 (original float bits) on stack so we can restore x0 for sign check later
        $this->emit('    str x0, [sp, #-16]!');

        // Handle negative: check sign bit
        $this->emit('    fcmp s0, #0.0');
        $this->emit("    b.ge {$posLbl}");
        // Print '-'
        $this->emit('    adrp x1, buffer');
        $this->emit('    add x1, x1, :lo12:buffer');
        $this->emit('    mov w3, #45');
        $this->emit('    strb w3, [x1]');
        $this->emit('    mov x2, #1');
        $this->emit('    mov x0, #1');
        $this->emit('    mov x8, #64');
        $this->emit('    svc #0');
        $this->emit('    fneg s0, s0');
        $this->emit("{$posLbl}:");

        // Integer part → x19, fractional → s2
        $this->emit('    fcvtzs x19, s0');
        $this->emit('    scvtf s1, x19');
        $this->emit('    fsub s2, s0, s1');

        // Print integer part (x0 = x19)
        $this->emit('    mov x0, x19');
        $this->emitPrintInt();

        // If fractional is exactly 0, skip decimal part entirely
        $skipDecLbl = $this->getNextLabel('pf_skip');
        $this->emit('    fcmp s2, #0.0');
        $this->emit("    b.eq {$skipDecLbl}");

        // Print '.'
        $this->emit('    adrp x1, buffer');
        $this->emit('    add x1, x1, :lo12:buffer');
        $this->emit('    mov w3, #46');
        $this->emit('    strb w3, [x1]');
        $this->emit('    mov x2, #1');
        $this->emit('    mov x0, #1');
        $this->emit('    mov x8, #64');
        $this->emit('    svc #0');

        // Multiply fractional × 10^6 then round to nearest integer
        $this->emit('    mov x19, #10');
        $this->emit('    scvtf s3, x19');
        for ($i = 0; $i < 6; $i++) {
            $this->emit('    fmul s2, s2, s3');
        }
        $this->emit('    fcvtns x19, s2');   // x19 = 6-digit fractional integer (rounded)

        // Build 6 ASCII digits in buffer[60..65] (MSB first, right-to-left)
        $this->emit('    adrp x20, buffer');
        $this->emit('    add x20, x20, :lo12:buffer');
        $this->emit('    add x20, x20, #60');      // x20 = buffer+60 (start)
        $this->emit('    add x21, x20, #5');        // x21 = buffer+65 (end, write here)
        $this->emit('    mov x22, #6');             // digit counter
        $this->emit('    mov x23, #10');
        $this->emit("{$buildLbl}:");
        $this->emit('    sdiv x24, x19, x23');
        $this->emit('    msub x25, x24, x23, x19');
        $this->emit('    add x25, x25, #48');
        $this->emit('    strb w25, [x21]');
        $this->emit('    sub x21, x21, #1');
        $this->emit('    mov x19, x24');
        $this->emit('    sub x22, x22, #1');
        $this->emit("    cbnz x22, {$buildLbl}");

        // Now buffer[60..65] has 6 ASCII digits (most significant first)
        // Strip trailing zeros from buffer+65 down to buffer+60
        $this->emit('    add x21, x20, #5');        // x21 = last byte (buffer+65)
        $this->emit("{$stripLbl}:");
        $this->emit('    ldrb w22, [x21]');
        $this->emit('    cmp w22, #48');
        $this->emit("    b.ne {$prtLbl}");
        $this->emit('    cmp x21, x20');            // don't strip past first digit
        $this->emit("    b.le {$prtLbl}");
        $this->emit('    sub x21, x21, #1');
        $this->emit("    b {$stripLbl}");

        $this->emit("{$prtLbl}:");
        // Print from buffer+60 to x21 (inclusive)
        $this->emit('    mov x1, x20');             // start pointer
        $this->emit('    sub x2, x21, x20');        // length - 1
        $this->emit('    add x2, x2, #1');          // length
        $this->emit('    mov x0, #1');
        $this->emit('    mov x8, #64');
        $this->emit('    svc #0');

        $this->emit("{$skipDecLbl}:");
        $this->emit('    ldr x0, [sp], #16');       // restore original x0
    }

    private function emitPrintNewline(): void
    {
        // Write '\n' via a single-char buffer
        $this->emit('    adrp x1, buffer');
        $this->emit('    add x1, x1, :lo12:buffer');
        $this->emit('    mov w2, #10');
        $this->emit('    strb w2, [x1]');
        $this->emit('    mov x2, #1');
        $this->emit('    mov x0, #1');
        $this->emit('    mov x8, #64');
        $this->emit('    svc #0');
    }

    private function emitPrintSpace(): void
    {
        $this->emit('    adrp x1, buffer');
        $this->emit('    add x1, x1, :lo12:buffer');
        $this->emit('    mov w2, #32');
        $this->emit('    strb w2, [x1]');
        $this->emit('    mov x2, #1');
        $this->emit('    mov x0, #1');
        $this->emit('    mov x8, #64');
        $this->emit('    svc #0');
    }

    private function emitStrlen(): void
    {
        $loopLbl = $this->getNextLabel('sl_loop');
        $doneLbl = $this->getNextLabel('sl_done');
        $this->emit('    mov x1, x0');
        $this->emit('    mov x0, #0');
        $this->emit("{$loopLbl}:");
        $this->emit('    ldrb w2, [x1, x0]');
        $this->emit('    cmp w2, #0');
        $this->emit("    b.eq {$doneLbl}");
        $this->emit('    add x0, x0, #1');
        $this->emit("    b {$loopLbl}");
        $this->emit("{$doneLbl}:");
    }

    private function emitSubstr(array $args): void
    {
        // substr(s, start, len)  → pointer to substring in buffer
        $s     = $args[0] ?? null;
        $start = $args[1] ?? null;
        $len   = $args[2] ?? null;

        // Evaluate s → x0
        if ($s !== null) $this->emitExprToX0($s);
        $this->emit('    str x0, [sp, #-32]!');

        // Evaluate start → x1
        if ($start !== null) $this->emitExprToX0($start);
        $this->emit('    str x0, [sp, #8]');

        // Evaluate len → x2
        if ($len !== null) $this->emitExprToX0($len);
        $this->emit('    mov x2, x0');

        $this->emit('    ldr x0, [sp]');           // x0 = string ptr
        $this->emit('    ldr x1, [sp, #8]');       // x1 = start
        $this->emit('    add sp, sp, #32');

        $this->emit('    add x0, x0, x1');         // x0 = s + start
        $this->emit('    adrp x3, now_buf');
        $this->emit('    add x3, x3, :lo12:now_buf');
        $this->emit('    mov x4, #0');

        $loopLbl = $this->getNextLabel('ss_loop');
        $doneLbl = $this->getNextLabel('ss_done');
        $this->emit("{$loopLbl}:");
        $this->emit('    cmp x4, x2');
        $this->emit("    b.ge {$doneLbl}");
        $this->emit('    ldrb w5, [x0, x4]');
        $this->emit('    strb w5, [x3, x4]');
        $this->emit('    add x4, x4, #1');
        $this->emit("    b {$loopLbl}");
        $this->emit("{$doneLbl}:");
        $this->emit('    strb wzr, [x3, x4]');     // null terminate
        $this->emit('    mov x0, x3');             // return pointer
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Helper: evaluate any expression, result in x0
    // ─────────────────────────────────────────────────────────────────────────

    private function emitExprToX0(mixed $ctx): void
    {
        if ($ctx instanceof \Context\IntLitContext) {
            $v = $ctx->INT_LIT()->getSymbol()->getText();
            $this->emit("    mov x0, #{$v}");
            return;
        }
        if ($ctx instanceof \Context\FloatLitContext) {
            $this->visitFloatLit($ctx);
            return;
        }
        if ($ctx instanceof \Context\StringLitContext) {
            $this->visitStringLit($ctx);
            return;
        }
        if ($ctx instanceof \Context\RuneLitContext) {
            $this->visitRuneLit($ctx);
            return;
        }
        if ($ctx instanceof \Context\TrueLitContext) {
            $this->emit('    mov x0, #1'); return;
        }
        if ($ctx instanceof \Context\FalseLitContext) {
            $this->emit('    mov x0, #0'); return;
        }
        if ($ctx instanceof \Context\NilLitContext) {
            $this->emit('    mov x0, #0'); return;
        }
        if ($ctx instanceof \Context\IdExprContext) {
            $this->visitIdExpr($ctx); return;
        }
        if ($ctx instanceof \Context\ArrayLitExprContext) {
            // Should not reach here in normal flow
            $this->emit('    mov x0, #0'); return;
        }
        $this->visit($ctx);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Type Inference (compile-time, best-effort)
    // ─────────────────────────────────────────────────────────────────────────

    private function inferType(mixed $ctx): string
    {
        if ($ctx instanceof \Context\IntLitContext)                              return 'int32';
        if ($ctx instanceof \Context\FloatLitContext)                            return 'float32';
        if ($ctx instanceof \Context\StringLitContext)                           return 'string';
        if ($ctx instanceof \Context\RuneLitContext)                             return 'rune';
        if ($ctx instanceof \Context\TrueLitContext
            || $ctx instanceof \Context\FalseLitContext)                         return 'bool';
        if ($ctx instanceof \Context\NilLitContext)                              return 'nil';

        if ($ctx instanceof \Context\IdExprContext) {
            $name = $ctx->ID()->getSymbol()->getText();
            return $this->varTypes[$name] ?? 'int32';
        }

        if ($ctx instanceof \Context\AddExprContext) {
            $l = $this->inferType($ctx->expr(0));
            $r = $this->inferType($ctx->expr(1));
            if ($l === 'float32' || $r === 'float32') return 'float32';
            if ($l === 'string' && $r === 'string') return 'string';
            return 'int32';
        }
        if ($ctx instanceof \Context\MulExprContext) {
            $l = $this->inferType($ctx->expr(0));
            $r = $this->inferType($ctx->expr(1));
            if ($l === 'float32' || $r === 'float32') return 'float32';
            return 'int32';
        }
        if ($ctx instanceof \Context\AndExprContext
            || $ctx instanceof \Context\OrExprContext
            || $ctx instanceof \Context\RelExprContext) return 'bool';
        if ($ctx instanceof \Context\EqExprContext) {
            $l = $this->inferType($ctx->expr(0));
            $r = $this->inferType($ctx->expr(1));
            if ($l === 'nil' || $r === 'nil') return 'nil';
            return 'bool';
        }

        if ($ctx instanceof \Context\ParenExprContext) {
            return $this->inferType($ctx->expr());
        }

        if ($ctx instanceof \Context\UnaryExprContext) {
            if ($ctx->NOT() !== null) return 'bool';
            return $this->inferType($ctx->expr());
        }

        if ($ctx instanceof \Context\CallExprContext) {
            $callee = $ctx->expr();
            if ($callee instanceof \Context\IdExprContext) {
                $fn = $callee->ID()->getSymbol()->getText();
                return match ($fn) {
                    'len'    => 'int32',
                    'now', 'substr', 'typeOf' => 'string',
                    default  => $this->funcReturnTypes[$fn] ?? 'int32',
                };
            }
            return 'nil';
        }

        if ($ctx instanceof \Context\TernaryExprContext) {
            return $this->inferType($ctx->expr(1));
        }

        if ($ctx instanceof \Context\IndexExprContext) {
            // Determine element type by stripping one dimension from base type
            $baseType = $this->inferType($ctx->expr(0));
            $t = ltrim($baseType, '*');   // strip pointer prefix if any
            if (str_starts_with($t, '[')) {
                $stripped = preg_replace('/^\[\d+\]/', '', $t);
                return ($stripped !== '' && $stripped !== null) ? $stripped : 'int32';
            }
            return 'int32';
        }

        return 'int32';
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Type Helpers
    // ─────────────────────────────────────────────────────────────────────────

    private function isFloatCtx(mixed $ctx): bool
    {
        return $this->inferType($ctx) === 'float32';
    }

    private function resolveTypeStr(\Context\TypeContext $typeCtx): string
    {
        if ($typeCtx->FLOAT32() !== null) return 'float32';
        if ($typeCtx->INT32() !== null)   return 'int32';
        if ($typeCtx->BOOL() !== null)    return 'bool';
        if ($typeCtx->STRING() !== null)  return 'string';
        if ($typeCtx->RUNE() !== null)    return 'rune';
        if ($typeCtx->STAR() !== null)    return '*' . $this->resolveTypeStr($typeCtx->type());
        if ($typeCtx->LBRACKET() !== null) {
            $sizeText    = $typeCtx->expr() !== null ? $typeCtx->expr()->getText() : '';
            $elementType = $typeCtx->type() !== null ? $this->resolveTypeStr($typeCtx->type()) : 'nil';
            return "[{$sizeText}]{$elementType}";
        }
        return 'nil';
    }

    private function extractAllDims(\Context\TypeContext $typeCtx): array
    {
        $dims    = [];
        $current = $typeCtx;
        while ($current !== null && $current->LBRACKET() !== null) {
            $size    = 0;
            $sizeCtx = $current->expr();
            if ($sizeCtx !== null) {
                $size = (int) $sizeCtx->getText();
            }
            $dims[]  = $size;
            $current = $current->type();
        }
        return $dims;
    }
}
