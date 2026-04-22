# Compilador Golampi - Fases 1 a 8

Proyecto académico de la asignatura **Organización de Lenguajes y Compiladores 2**
Universidad San Carlos de Guatemala — Facultad de Ingeniería — 1er Semestre 2026

---

## Descripción

**Golampi** es un compilador completo para un lenguaje académico inspirado en Go (Golang), implementado íntegramente en **PHP 8** usando el generador de analizadores **ANTLR4**. El compilador traduce código fuente `.golampi` a ensamblador **ARM64 (AArch64)**, lo ensambla con las herramientas `aarch64-linux-gnu-as/ld` y ejecuta el binario resultante mediante **QEMU**, mostrando la salida estándar directamente en la interfaz web.

### Pipeline de compilación

```
Código fuente (.golampi)
  └─ Lexer ANTLR4 (tokens)
  └─ Parser ANTLR4 (árbol sintáctico)
  └─ SemanticVisitor (tabla de símbolos + validación de tipos)
  └─ ARM64Visitor (generación de ensamblador AArch64)
  └─ aarch64-linux-gnu-as / ld (ensamblado y enlazado)
  └─ qemu-aarch64 (ejecución y captura de salida)
```

---

## Características Técnicas Destacadas

| Característica | Detalle |
|---|---|
| **Evaluación de corto-circuito** | `&&` y `||` implementados con `cbnz`/`cbz`; el segundo operando no se evalúa si el primero determina el resultado |
| **Stack Frame Dinámico** | El tamaño del frame se calcula después de visitar el cuerpo de cada función y se alinea obligatoriamente a 16 bytes (`ceil(offset/16)*16`). El prólogo es emitido de forma diferida |
| **Separación de segmentos de memoria** | Variables locales en el **stack** (`[x29, #offset]`); variables y constantes globales en la sección **`.data`** como etiquetas `.xword`; strings como `.asciz`; floats como `.single` |
| **Coprocesador matemático Float32** | Las operaciones sobre `float32` usan los registros `s0–s31` y las instrucciones `fadd`, `fsub`, `fmul`, `fdiv`. Los valores viajan como patrones de bits en `w0` entre instrucciones enteras y de punto flotante |
| **Punteros** | Soporte de `&` (dirección de) y `*` (desreferencia) en tipos (`*int32`) y expresiones |
| **Hoisting de funciones** | Pre-scan del árbol antes del visitor principal; permite llamadas a funciones declaradas más adelante en el archivo |
| **Timeout de seguridad** | La ejecución QEMU tiene un límite de **5 segundos** (`timeout 5 qemu-aarch64`) para evitar bloqueos por ciclos infinitos |

---

## Requisitos del Sistema

| Herramienta | Versión mínima | Instalación (Debian/Ubuntu) |
|---|---|---|
| PHP | 8.0 | `apt install php8.x-cli` |
| Java JDK | 11 | `apt install default-jdk` |
| aarch64-linux-gnu-as/ld | cualquiera | `apt install binutils-aarch64-linux-gnu` |
| qemu-aarch64 | cualquiera | `apt install qemu-user` |
| Composer | 2.x | [getcomposer.org](https://getcomposer.org) |

---

## Instalación y Ejecución

```bash
# 1. Clonar o descomprimir el proyecto
cd OLC2_Proyecto#2

# 2. Instalar dependencias PHP (runtime de ANTLR4)
composer install

# 3. (Opcional) Regenerar el parser si se modificó la gramática
java -jar antlr-4.13.2-complete.jar \
     -Dlanguage=PHP -visitor -no-listener \
     -o src/parser grammar/Golampi.g4

# 4. Crear el directorio de salida si no existe
mkdir -p output

# 5. Levantar el servidor de desarrollo
php -S localhost:8000 -t public/
```

Abrir el navegador en: **http://localhost:8000**

---

## Estructura del Proyecto

```
OLC2_Proyecto#2/
├── grammar/
│   └── Golampi.g4              # Gramática ANTLR4 (fuente de verdad)
├── src/
│   ├── Compiler.php            # Orquestador del pipeline
│   ├── Codegen/
│   │   └── ARM64Visitor.php    # Generador de código ARM64
│   ├── Semantic/
│   │   ├── SemanticVisitor.php # Análisis semántico + tabla de símbolos
│   │   ├── Environment.php     # Entorno de scopes anidados
│   │   └── Symbol.php          # Entrada de la tabla de símbolos
│   ├── Utils/
│   │   ├── LexerErrorListener.php
│   │   └── ParserErrorListener.php
│   └── parser/                 # Generado por ANTLR4 — no editar
├── public/
│   ├── index.html              # GUI web (SPA sin framework)
│   └── api.php                 # Endpoint HTTP del compilador
├── docs/                       # Documentación
├── tests/                      # Casos de prueba .golampi
├── output/                     # Artefactos de la última compilación
└── composer.json
```

---

## Tipos de Datos Soportados

| Tipo | Descripción | Ejemplo |
|---|---|---|
| `int32` | Entero de 32 bits con signo | `var x int32 = 42` |
| `float32` | Flotante de precisión simple | `var pi float32 = 3.14` |
| `bool` | Booleano | `var ok bool = true` |
| `rune` | Carácter Unicode (valor ASCII) | `var c rune = 'A'` |
| `string` | Cadena de texto | `var s string = "hola"` |
| `[N]T` | Arreglo de tamaño fijo | `var arr [5]int32` |
| `*T` | Puntero a tipo T | `var p *int32 = &x` |

---

## Funciones Nativas (Built-ins)

| Función | Retorno | Descripción |
|---|---|---|
| `fmt.Println(expr)` | — | Imprime en stdout con salto de línea |
| `len(arr)` | `int32` | Tamaño de un arreglo (compilación) |
| `now()` | `string` | Marca de tiempo actual |
| `substr(s, i, n)` | `string` | Subcadena |
| `typeOf(expr)` | `string` | Nombre del tipo en tiempo de ejecución |
