# Manual Técnico — Golampi Compiler

## 1. Arquitectura General

El compilador Golampi sigue una arquitectura monolítica de compilación clásica en cinco fases:

```
Código Fuente Golampi
      ↓
Análisis Léxico (ANTLRv4 GolampiLexer)
      ↓
Análisis Sintáctico (ANTLRv4 GolampiParser → ParseTree)
      ↓
Análisis Semántico (SemanticVisitor: tabla de símbolos, verificación de tipos)
      ↓
Generación de Código (ARM64Visitor → ensamblador AArch64)
      ↓
Ensamblado + Enlazado + Ejecución (as, ld, qemu-aarch64)
```

## 2. Tecnologías

| Componente | Tecnología |
|---|---|
| Lenguaje de implementación | PHP 8.x (strict types) |
| Generador de analizadores | ANTLRv4 (target PHP) |
| Arquitectura objetivo | ARM64 / AArch64 |
| Emulador | QEMU (qemu-aarch64) |
| Frontend | HTML5 / CSS3 / JavaScript vanilla |

## 3. Estructura de Archivos

```
src/
├── Compiler.php           — Orquestador: conecta las 5 fases
├── Semantic/
│   ├── SemanticVisitor.php — Análisis semántico (Visitor sobre el ParseTree)
│   ├── Environment.php     — Tabla de símbolos con scopes anidados
│   └── Symbol.php          — Entrada de la tabla de símbolos
├── Codegen/
│   └── ARM64Visitor.php    — Generador de código AArch64
├── Utils/
│   ├── LexerErrorListener.php
│   └── ParserErrorListener.php
└── parser/                 — Auto-generado por ANTLRv4 (no editar)
grammar/
└── Golampi.g4              — Gramática formal del lenguaje
public/
├── api.php                 — Endpoint HTTP
└── index.html              — Interfaz gráfica
```

## 4. Gramática (Golampi.g4)

La gramática define el lenguaje Golampi con los siguientes elementos:

- **Tipos**: `int32`, `float32`, `bool`, `rune`, `string`, arreglos `[N]type`, punteros `*type`
- **Declaraciones**: `var`, `const`, `func` (con hoisting)
- **Declaración corta**: `:=` (solo dentro de funciones)
- **Control de flujo**: `if/else`, `switch/case/default`, `for` (clásico, condicional, infinito)
- **Transferencia**: `return`, `break`, `continue`
- **Operadores**: aritméticos, relacionales, lógicos (con cortocircuito), asignación compuesta
- **Literales de arreglo**: `[N]type{elem, ...}` (soporta coma trailing, anidación)
- **Expresiones**: precedencia definida por alternativas en la gramática

## 5. Análisis Semántico (SemanticVisitor)

### Pasadas de análisis
1. **Hoisting (primera pasada)**: Registra todas las firmas de funciones antes de visitar sus cuerpos, permitiendo llamadas forward.
2. **Visita completa (segunda pasada)**: Recorre el árbol de análisis verificando tipos y scopes.

### Tabla de Símbolos
- Implementada como cadena de objetos `Environment` con puntero al scope padre.
- Scopes: global → función → bloque (for, if, etc.)
- Cada símbolo almacena: nombre, tipo, categoría (variable/constante/función/parámetro), línea, columna.

### Verificaciones implementadas
- Declaración de variables antes de uso
- Tipos incompatibles en asignaciones
- Operadores con tipos incompatibles (incluyendo cortocircuito `&&`/`||`)
- Aridad y tipos de argumentos en llamadas a funciones
- Tipo de retorno en sentencias `return`
- Protección de constantes contra reasignación
- Índice de arreglo debe ser `int32`
- Declaración corta no válida en scope global

## 6. Generación de Código ARM64 (ARM64Visitor)

### Modelo de Memoria

**Stack frame (por función)**:
```
[x29 + 0]   = saved x29 (frame pointer)
[x29 + 8]   = saved x30 (link register)
[x29 + 16]  = primer parámetro / primera variable local
[x29 + 24]  = segundo parámetro / segunda variable local
...
```

El frame size para funciones no-main es fijo en **512 bytes** (garantiza suficiente espacio para variables, arreglos y llamadas recursivas). Para `_start` (main), se calcula dinámicamente.

### Registro Convención

| Registro | Uso |
|---|---|
| x0 | Resultado de expresiones / primer argumento / valor de retorno |
| x1–x7 | Argumentos adicionales / temporales |
| x8 | Número de syscall (antes de `svc #0`) |
| x19–x25 | Temporales en `emitPrintFloat` |
| x29 | Frame pointer |
| x30 | Link register |
| s0–s3 | Registros de punto flotante (float32 operations) |

### Tipos de Datos en Memoria

Todos los valores se almacenan en slots de **8 bytes** (64-bit) en el stack:
- `int32`, `bool`, `rune`: valor en bits 0–31, bits 32–63 = 0
- `float32`: bits IEEE 754 en bits 0–31 (via `fmov w0, s0`), bits 32–63 = 0
- `string`, punteros: dirección de 64 bits
- Arreglos: elementos contiguos en el stack, 8 bytes por elemento

### Arreglos

**Arreglos locales** (declarados en función): almacenados en el stack frame, acceso mediante offset fijo desde x29.

**Arreglos como parámetros**: pasados por dirección (registro contiene la dirección base). El acceso `arr[i]` usa la dirección del puntero para calcular la dirección del elemento.

**Fórmula de offset** para `arr[i][j]` en arreglo `[M][N]type`:
```
offset = baseOffset + (i * N * 8) + (j * 8)
```

### Funciones Embebidas

| Función | Implementación |
|---|---|
| `fmt.Println(args...)` | Itera args, detecta tipo en tiempo de compilación, syscall write(1,...) |
| `len(arr\|string)` | Arreglo: valor en tabla `varSizes`; string: loop strlen en runtime |
| `now()` | Cadena con fecha/hora de compilación (embebida en `.data`) |
| `substr(s, start, len)` | Copia `len` bytes desde `s+start` al buffer `now_buf`, retorna puntero |
| `typeOf(expr)` | Inferencia de tipo en compile-time, retorna puntero a string del tipo |

### Impresión de Flotantes

Algoritmo simplificado en ARM64:
1. Separar parte entera (`fcvtzs`) y fraccionaria (`fsub`)
2. Imprimir parte entera con Itoa
3. Imprimir "."
4. Multiplicar fraccionaria × 10^6 y redondear (`fcvtns`)
5. Construir 6 dígitos en buffer, eliminar ceros finales

## 7. Interfaz HTTP (api.php)

El endpoint `POST /api.php` recibe `{"code": "..."}` y:
1. Llama a `Compiler::compile()`
2. Si hay errores, retorna JSON con lista de errores
3. Si éxito: guarda `.s` → llama `aarch64-linux-gnu-as` → `aarch64-linux-gnu-ld` → `timeout 5 qemu-aarch64`
4. Retorna `{success, errors[], symbols[], assembly, qemuOutput}`

## 8. Dependencias

```bash
# Producción
php >= 8.1
java >= 11                    # Solo para regenerar parser
aarch64-linux-gnu-as          # Ensamblador binutils cross-compile
aarch64-linux-gnu-ld          # Linker binutils cross-compile
qemu-aarch64                  # Emulador ARM64

# PHP (composer)
antlr4/antlr4-php-runtime
```

## 9. Cómo Regenerar el Parser

Después de modificar `grammar/Golampi.g4`:

```bash
java -jar antlr-4.13.2-complete.jar -Dlanguage=PHP -visitor -no-listener \
     -o src/parser grammar/Golampi.g4
cp src/parser/grammar/*.php src/parser/
```
