# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project Overview

**Golampi** is an educational compiler for a Go-like language, implemented in PHP 8.x. It targets ARM64 assembly executed via QEMU. Built for Organización de Lenguajes y Compiladores 2 (OLC2), Universidad San Carlos de Guatemala, 1er Semestre 2026.

## Commands

**Install dependencies:**
```bash
composer install
```

**Regenerate ANTLR4 parser** (required after any change to `grammar/Golampi.g4`):
```bash
java -jar antlr-4.13.2-complete.jar -Dlanguage=PHP -visitor -no-listener -o src/parser grammar/Golampi.g4
```

**Run development server:**
```bash
php -S localhost:8000 -t public
```

**Test compiler without frontend:**
```bash
php test_compiler.php
```

**Manually assemble and run output:**
```bash
aarch64-linux-gnu-as -o output/programa.o output/programa.s
aarch64-linux-gnu-ld -o output/programa output/programa.o
timeout 5 qemu-aarch64 output/programa
```

## Architecture

The compiler follows a classic pipeline using the **Visitor Pattern**:

```
Browser (public/index.html)
  → POST /public/api.php
    → src/Compiler.php
      1. ANTLR4 Lexer (src/parser/GolampiLexer.php)
      2. ANTLR4 Parser (src/parser/GolampiParser.php) → parse tree
      3. SemanticVisitor (src/Semantic/SemanticVisitor.php) → symbol table + errors
      4. ARM64Visitor (src/Codegen/ARM64Visitor.php) → ARM64 assembly string
    → api.php calls aarch64-linux-gnu-as / ld / qemu-aarch64
  ← JSON: { success, errors[], symbols[], assembly, qemuOutput }
```

### Key files

| File | Role |
|---|---|
| `grammar/Golampi.g4` | ANTLR4 grammar — source of truth for language syntax |
| `src/Compiler.php` | Entry point: wires lexer → parser → semantic → codegen |
| `src/Semantic/SemanticVisitor.php` | Type checking, scope analysis, symbol table population |
| `src/Semantic/Environment.php` | Hierarchical scope / symbol table (parent-chain lookup) |
| `src/Semantic/Symbol.php` | Symbol entry: name, type, category, value, line, column, params |
| `src/Codegen/ARM64Visitor.php` | Emits ARM64 assembly for each grammar rule |
| `public/api.php` | HTTP endpoint: compiles, assembles, links, runs via QEMU, returns JSON |
| `src/parser/` | **Auto-generated** by ANTLR4 — never edit manually |

### Semantic visitor

`SemanticVisitor` does a two-pass analysis: a **hoisting pre-scan** registers all top-level function signatures before the main visit, so forward calls resolve correctly. The symbol table is built as a tree of `Environment` objects; each scope has a parent reference for chain lookup.

Built-in functions pre-registered: `len`, `now`, `substr`, `typeOf`, `fmt.Println`.

### Code generation

`ARM64Visitor` emits AArch64 assembly. Local variables are stored on the stack (currently fixed 64-byte frame — dynamic sizing is a known TODO). Strings/floats go in `.section .data` with labels; code in `.section .text`. Register `x0` is the accumulator for expression results; `x0–x7` are used for function arguments following the ABI.

### Frontend

`public/index.html` is a self-contained single-page app (no framework). It communicates with the backend via `fetch()` POST. On success it displays the generated assembly; on error it displays the structured error list.

## Important implementation notes

- **Never edit files in `src/parser/`** — they are regenerated from `grammar/Golampi.g4`.
- After modifying `Golampi.g4`, always regenerate the parser before testing.
- `docs/ruta.md` is the authoritative requirements specification (492 lines) — consult it for feature completeness.
- `docs/faltante.md` tracks known gaps (missing visitor methods, unimplemented codegen features).
- The `output/` directory contains artifacts from the last compilation run; they are overwritten on each compile.
- All PHP source files use `declare(strict_types=1)`.
- `App\` namespace maps to `src/` via PSR-4 (see `composer.json`).
