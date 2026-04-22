# Análisis de Brechas — Golampi Compiler

> Basado en `docs/Enunciado.pdf`, `docs/ruta.md` y el estado actual del código fuente.
> Fecha: 2026-04-16

---

## FASE 4 — Análisis Semántico (SemanticVisitor.php)

### Crítico
| # | Qué falta | Detalle |
|---|-----------|---------|
| 1 | `visitConstDecl` | No existe ningún método para constantes. Las constantes no se registran en la tabla de símbolos ni se valida su tipo. |
| 2 | `visitTransferStmt` | No existe. Falta: (a) validar que `return` retorne el tipo declarado en la firma de la función; (b) reportar error si `break`/`continue` están fuera de un `for` o `switch`. |
| 3 | `visitForStmt` | No existe. Falta validar que la condición del `for` sea de tipo `bool`. |
| 4 | `visitSwitchStmt` | No existe. Falta validar que los `case` sean del mismo tipo que la expresión del `switch`. |
| 5 | Validación de aridad y tipos en llamadas a funciones de usuario | `visitCallExpr` no verifica número ni tipos de argumentos al llamar a funciones definidas por el usuario. El enunciado exige error semántico si la aridad es incorrecta. |
| 6 | Validación de tipo de retorno | No hay seguimiento del tipo de retorno esperado (`$currentReturnType`) al entrar a una función, por lo que `return` nunca valida si el valor devuelto coincide con la firma. |

### Alta prioridad
| # | Qué falta | Detalle |
|---|-----------|---------|
| 7 | `rune` en operaciones aritméticas | `checkArithmeticType` no incluye `rune`. El enunciado especifica: `rune + int32 → int32`, `rune + float32 → float32`. |
| 8 | Propagación de `nil` | Las operaciones sobre `nil` deben retornar `nil` y generar error semántico. Actualmente `nil` se retorna silenciosamente sin generar error. |
| 9 | INC / DEC en `idExpr` | La gramática permite `ID++` y `ID--` como expresión. El visitante semántico no valida que el operando sea numérico. |

---

## FASE 5 — Generación de Código ARM64 (ARM64Visitor.php)

### Crítico
| # | Qué falta | Detalle |
|---|-----------|---------|
| 10 | `visitConstDecl` | No existe. Las constantes declaradas con `const` no generan ningún código. |
| 11 | `visitIdExpr` | No existe. Acceder a una variable o ejecutar `ID++` / `ID--` no genera código. Sin este método, las variables solo funcionan dentro de expresiones que ya las cargan explícitamente. |
| 12 | `visitStringLit` | No existe. Los literales de cadena no generan referencia a `.data` ni a `adrp`/`add`. |
| 13 | `visitRuneLit` | No existe. Los literales de rune (`'a'`) no generan código. |
| 14 | `visitFloatLit` | Solo tiene un comentario `// TODO: float`. Las operaciones con `float32` no generan nada útil. |
| 15 | `fmt.Println` para tipos no enteros | El algoritmo Itoa solo funciona para `int32`. No hay manejo de: `string` (syscall write directa), `bool` (imprimir `"true"`/`"false"`), `float32`, `rune`. |
| 16 | `visitAndExpr` / `visitOrExpr` | No existen. Las expresiones `&&` y `||` no generan código. El enunciado y la ruta exigen **evaluación de corto circuito** (`cbnz`/`cbz`). |

### Alta prioridad
| # | Qué falta | Detalle |
|---|-----------|---------|
| 17 | Operaciones `float32` | No hay uso de registros `s0–s31` ni instrucciones `fadd`, `fsub`, `fmul`, `fdiv`, `fcvt`, `scvtf`. Todo el código flotante queda sin compilar. |
| 18 | Strings en sección `.data` | No se generan etiquetas `.ascii` ni se usa `adrp` + `add` para referenciarlas. El ruta.md indica esto como tarea ALTA. |
| 19 | INC / DEC (`++` / `--`) | El parser acepta `ID++` e `ID--` en `idExpr` pero el ARM64Visitor no genera instrucciones `add`/`sub` para ellos. |
| 20 | Built-ins en ARM64: `len`, `now`, `substr`, `typeOf` | Las funciones integradas están registradas en el análisis semántico pero no hay ningún bloque en `visitCallExpr` que las maneje. Son exigibles según el checklist final. |
| 21 | Múltiples valores de retorno | La gramática permite `typeList` con varios tipos y el checklist marca "Funciones con múltiples valores de retorno" como ALTA. No hay soporte en el Visitor de codegen. |
| 22 | Arreglos multidimensionales | El tipo `[N][M]T` es reconocido por la gramática, pero `visitIndexExpr` solo maneja un nivel de índice. El acceso `a[i][j]` no genera código correcto. |
| 23 | Stack frame dinámico | El tamaño está fijado en `$frameSize = 64`. Funciones con muchos parámetros y variables locales pueden desbordar el frame. Debería calcularse dinámicamente. |

---

## FASE 6 — Ensamblaje y Ejecución (api.php)

| # | Qué falta | Detalle |
|---|-----------|---------|
| 24 | Timeout de ejecución QEMU | La ruta indica: "matar el proceso si excede 5 segundos (bucles infinitos)". `shell_exec` no tiene límite de tiempo, por lo que un `for{}` infinito cuelga el servidor indefinidamente. Solución: `timeout 5 qemu-aarch64 ...` o `proc_open` + `alarm`. |

---

## FASE 7 — Interfaz Gráfica (index.html)

| # | Qué falta | Detalle |
|---|-----------|---------|
| 25 | Consola muestra salida QEMU, no ARM64 | La especificación de la ruta dice: *"Consola de salida: muestra el ARM64 generado (éxito) o los errores (fallo)"*. La implementación actual muestra la salida del programa ejecutado. Revisar con el auxiliar si el requisito es el ensamblador o la salida del programa (hay ambigüedad con el ítem del checklist "fmt.Println funcional"). |

---

## FASE 9 — Documentación

Ninguno de los documentos requeridos existe actualmente:

| # | Archivo requerido | Prioridad en ruta.md |
|---|-------------------|----------------------|
| 26 | `docs/gramatica.md` — Gramática formal completa en EBNF/ANTLR4 | CRÍTICA |
| 27 | `docs/manual-usuario.md` — Instalación, uso de GUI, capturas | CRÍTICA |
| 28 | `README.md` — Descripción, requisitos, instalación rápida | ALTA |
| 29 | `docs/diagrama-clases.md` — Diagrama UML de clases del compilador | ALTA |
| 30 | `docs/flujo-tabla-simbolos.md` — Diagrama de flujo de la tabla de símbolos | ALTA |
| 31 | `tests/` — Al menos 10 casos de prueba `.golampi` con salida esperada documentada | ALTA |

---

## Pendiente de infraestructura

| # | Qué falta | Detalle |
|---|-----------|---------|
| 32 | Regenerar el parser ANTLR4 | El token `AMP` (`&`) fue agregado a `Golampi.g4` pero los archivos PHP en `src/parser/` son de una versión anterior. Ejecutar: `java -jar antlr-4.13.2-complete.jar -Dlanguage=PHP -visitor -no-listener -o src/parser grammar/Golampi.g4` |

---

## Resumen por prioridad

| Prioridad | Ítems |
|-----------|-------|
| **Crítico** (sin esto, casos de prueba básicos fallan) | 1–16 |
| **Alta** (funcionalidad importante del enunciado) | 17–25 |
| **Documentación** (entregable formal obligatorio) | 26–31 |
| **Infraestructura** | 32 |
