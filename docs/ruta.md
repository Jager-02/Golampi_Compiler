|  |
| --- |
| *UNIVERSIDAD SAN CARLOS DE GUATEMALA*  *Facultad de Ingeniería — Ingeniería en Ciencias y Sistemas*  **Organización de Lenguajes y Compiladores 2**  **RUTA DE DESARROLLO**  Golampi Compiler — Proyecto 2, 1er Semestre 2026  *Guía paso a paso para la elaboración completa del compilador*  Elaboración: 13/03/2026 → 29/04/2026 | Calificación: 30/04 → 07/05/2026 |

# **1. Resumen General del Proyecto**

El Golampi Compiler es un compilador completo para un lenguaje académico inspirado en Go (Golang). Implementa las fases clásicas de compilación: análisis léxico, sintáctico y semántico, generación de código ensamblador ARM64, ensamblaje y ejecución mediante QEMU. Todo expuesto a través de una interfaz web interactiva construida con PHP en el backend y HTML/CSS/JS en el frontend.

|  |
| --- |
| **Datos clave del proyecto**  ▸ Ponderación: 50 puntos  ▸ Tiempo estimado: 40 horas de desarrollo  ▸ Lenguaje de implementación: PHP  ▸ Generador de analizadores: ANTLRv4  ▸ Frontend: HTML + CSS + JavaScript  ▸ Target de compilación: ARM64 (AArch64) ejecutado con QEMU  ▸ Patrón de diseño: Visitor Pattern sobre el árbol generado por ANTLR4 |

## **1.1 Arquitectura General**

La arquitectura es monolítica cliente/servidor. Toda la lógica del compilador reside exclusivamente en el backend PHP. El frontend es un intermediario que envía código fuente y muestra resultados.

|  |  |  |  |
| --- | --- | --- | --- |
| **Frontend**  *HTML/JS/CSS* | **Backend PHP**  *Compilador + rutas* | **ANTLR4**  *Léxico + Sintáctico* | **QEMU**  *Ejecución ARM64* |

## **1.2 Tabla de Progreso Global**

Usa esta tabla como referencia de seguimiento durante todo el desarrollo. Completa el porcentaje a medida que avances.

|  |  |  |  |  |
| --- | --- | --- | --- | --- |
| **Fase** | **Nombre** | **Período estimado** | **Estado** | **Avance** |
| **0** | **Configuración del entorno** | Semana 1 | **PENDIENTE** | \_\_\_\_% |
| **1** | **Diseño de la Gramática Golampi** | Semanas 1-2 | **PENDIENTE** | \_\_\_\_% |
| **2** | **Análisis Léxico (ANTLR4 Lexer)** | Semana 2 | **PENDIENTE** | \_\_\_\_% |
| **3** | **Análisis Sintáctico (ANTLR4 Parser)** | Semana 2-3 | **PENDIENTE** | \_\_\_\_% |
| **4** | **Análisis Semántico + Tabla de Símbolos** | Semanas 3-4 | **PENDIENTE** | \_\_\_\_% |
| **5** | **Generación de Código ARM64** | Semanas 4-5 | **PENDIENTE** | \_\_\_\_% |
| **6** | **Ensamblaje y Ejecución (QEMU)** | Semana 5 | **PENDIENTE** | \_\_\_\_% |
| **7** | **Interfaz Gráfica (GUI)** | Semanas 3-5 (paralelo) | **PENDIENTE** | \_\_\_\_% |
| **8** | **Reportes (Errores + Tabla Símbolos)** | Paralelo a fases 4-5 | **PENDIENTE** | \_\_\_\_% |
| **9** | **Documentación y Manual de Usuario** | Semana 6 | **PENDIENTE** | \_\_\_\_% |

|  |
| --- |
| **FASE 0 — Configuración del Entorno de Desarrollo**  *Prerequisito obligatorio antes de escribir cualquier línea de código* |

Esta fase no produce funcionalidades visibles, pero es la base sobre la que todo lo demás se construye. Un entorno mal configurado genera problemas difíciles de depurar en las fases posteriores.

## **Herramientas a instalar**

|  |  |  |  |
| --- | --- | --- | --- |
| **#** | **Tarea / Entregable** | **Prioridad** | **Criterio de éxito** |
| **1** | Instalar PHP 8.x y configurar servidor Apache o PHP built-in server | **CRÍTICA** | *php -v retorna 8.x* |
| **2** | Instalar Java JDK 11+ (requerido por ANTLR4) | **CRÍTICA** | *java -version funciona* |
| **3** | Descargar antlr4-4.x-complete.jar y agregar alias antlr4 / grun | **CRÍTICA** | *antlr4 imprime ayuda* |
| **4** | Instalar aarch64-linux-gnu-as (binutils-aarch64-linux-gnu) | **ALTA** | *El comando existe en PATH* |
| **5** | Instalar qemu-user y qemu-aarch64-static | **ALTA** | *qemu-aarch64 funciona* |
| **6** | Crear repositorio GitHub y agregar al auxiliar (AllVides/DiegoCali/rubenralda) | **ALTA** | *Repo visible en GitHub* |
| **7** | Definir estructura de carpetas del proyecto | **ALTA** | *Estructura documentada* |

## **Estructura de carpetas recomendada**

|  |
| --- |
| **Organización del repositorio**  golampi-compiler/  ├── grammar/ ← Archivos .g4 de ANTLR4  ├── src/ ← Código PHP del compilador  │ ├── lexer/ ← Código generado por ANTLR4  │ ├── parser/ ← Código generado por ANTLR4  │ ├── visitor/ ← Visitor semántico y de codegen  │ ├── semantic/ ← Tabla de símbolos, entornos  │ └── codegen/ ← Generador ARM64  ├── public/ ← Frontend HTML/CSS/JS  ├── output/ ← Archivos .s generados  ├── docs/ ← Documentación Markdown  └── tests/ ← Casos de prueba .golampi |

|  |
| --- |
| **✅ Criterio de salida de la Fase 0**  El servidor PHP responde, Java está disponible, ANTLR4 genera código, QEMU ejecuta binarios ARM64 de prueba, y el repositorio existe con la estructura base. |

|  |
| --- |
| **FASE 1 — Diseño de la Gramática Formal de Golampi**  *El corazón del compilador: sin gramática correcta, nada más funciona* |

La gramática formal define exactamente qué es un programa válido en Golampi. Se escribe en el formato EBNF de ANTLR4 dentro de un archivo .g4. Es el documento más importante del proyecto porque todo lo demás (Lexer, Parser, Visitor) se deriva de él.

## **Elementos léxicos a definir (tokens)**

|  |  |  |  |
| --- | --- | --- | --- |
| **#** | **Tarea / Entregable** | **Prioridad** | **Criterio de éxito** |
| **1** | Palabras reservadas: var, const, func, if, else, for, switch, case, default, return, break, continue, nil, true, false | **CRÍTICA** | *Tokens reconocidos sin ambigüedad* |
| **2** | Tipos: int32, float32, bool, rune, string | **CRÍTICA** | *Tipos identificados como tokens* |
| **3** | Literales: enteros, flotantes, strings, runes, bool | **CRÍTICA** | *Todos los literales parsean* |
| **4** | Operadores: +, -, \*, /, %, ==, !=, <, >, <=, >=, &&, ||, !, =, :=, +=, -=, \*=, /=, ++, -- | **CRÍTICA** | *Todos los operadores tokenizados* |
| **5** | Comentarios de una línea (//) y multilínea (/\* \*/) | **ALTA** | *Comentarios ignorados correctamente* |
| **6** | Identificadores válidos (letras, dígitos, \_, no inicia con dígito) | **CRÍTICA** | *Regex correcto en Lexer* |
| **7** | Whitespace e indentación ignorados | **ALTA** | *Espacios no rompen el análisis* |

## **Reglas sintácticas a definir (parser rules)**

|  |  |  |  |
| --- | --- | --- | --- |
| **#** | **Tarea / Entregable** | **Prioridad** | **Criterio de éxito** |
| **1** | Regla raíz: programa = lista de declaraciones globales (variables, constantes, funciones) | **CRÍTICA** | *Programa completo parsea* |
| **2** | Declaraciones de variables: var id type y var id type = expr | **CRÍTICA** | *Ambas formas parsean* |
| **3** | Declaración corta: id := expr | **CRÍTICA** | *Solo válida dentro de bloques* |
| **4** | Declaración de constantes: const id type = expr | **ALTA** | *Parsea correctamente* |
| **5** | Funciones con 0 o más parámetros, 0, 1 o múltiples retornos | **CRÍTICA** | *Firma de función parsea* |
| **6** | Bloque de sentencias { stmts } | **CRÍTICA** | *Bloques anidados parsean* |
| **7** | Sentencia if / else if / else | **CRÍTICA** | *Todas las variantes parsean* |
| **8** | Sentencia switch con case y default | **ALTA** | *Switch completo parsea* |
| **9** | Sentencia for (3 variantes: clásico, while-like, infinito) | **CRÍTICA** | *Tres formas parsean* |
| **10** | break, continue, return (con o sin expresión) | **CRÍTICA** | *Transfers parsean en contexto* |
| **11** | Arreglos: declaración simple, inicializada, acceso por índice, multidimensional | **ALTA** | *Acceso a arreglos parsea* |
| **12** | Expresiones: aritméticas, relacionales, lógicas, con precedencia correcta | **CRÍTICA** | *Precedencia de operadores correcta* |
| **13** | Llamada a función: id(args) y built-ins: fmt.Println, len, now, substr, typeOf | **CRÍTICA** | *Llamadas parsean* |
| **14** | Operadores de puntero: & y \* (para paso por referencia) | **ALTA** | *Punteros parsean* |

|  |
| --- |
| **⚠️ Reglas críticas de la gramática Golampi**  ▸ No hay paréntesis alrededor de condiciones en if/for/switch.  ▸ La declaración corta (:=) solo es válida dentro de funciones, NUNCA en el ámbito global.  ▸ Los operadores && y || deben implementar evaluación de corto circuito.  ▸ Debe existir exactamente una función main; sin parámetros y sin retorno.  ▸ El lenguaje soporta hoisting: las funciones pueden llamarse antes de ser definidas.  ▸ Los arreglos tienen tamaño fijo determinado en tiempo de compilación. |

|  |
| --- |
| **✅ Criterio de salida de la Fase 1**  El archivo Golampi.g4 compila sin errores con ANTLR4, genera Lexer y Parser, y todos los casos de prueba básicos son reconocidos por grun. |

|  |
| --- |
| **FASE 2 — Análisis Léxico (ANTLRv4 Lexer)**  *Transformar el código fuente en una secuencia de tokens* |

El análisis léxico es la primera fase del compilador. Lee el código fuente carácter a carácter y lo convierte en una secuencia de tokens con tipo, valor, línea y columna. ANTLR4 genera este Lexer automáticamente a partir de las reglas léxicas del archivo .g4.

## **Tareas de implementación**

|  |  |  |  |
| --- | --- | --- | --- |
| **#** | **Tarea / Entregable** | **Prioridad** | **Criterio de éxito** |
| **1** | Generar el Lexer PHP con ANTLR4: antlr4 -Dlanguage=PHP Golampi.g4 | **CRÍTICA** | *Archivos PHP del Lexer generados* |
| **2** | Integrar el Lexer generado en la estructura src/lexer/ | **CRÍTICA** | *Lexer importable desde PHP* |
| **3** | Crear endpoint PHP que recibe código fuente y retorna la lista de tokens (JSON) | **ALTA** | *API /compile funciona* |
| **4** | Implementar recolección de errores léxicos sin detener el análisis | **CRÍTICA** | *Errores registrados con línea/columna* |
| **5** | Probar con identificadores inválidos, símbolos no reconocidos (@, $, #) | **ALTA** | *Errores detectados correctamente* |

## **Tipos de errores léxicos a detectar**

|  |  |  |
| --- | --- | --- |
| **Error léxico** | **Ejemplo que lo produce** | **Mensaje esperado** |
| Símbolo no reconocido | var x@ int32 = 5 | *Carácter ilegal '@' en línea N, columna M* |
| Literal de rune mal formado | var c rune = 'ab' | *Literal de rune inválido* |
| String sin cerrar | var s string = "hola | *String no terminado* |
| Número mal formado | var x float32 = 3.14.2 | *Literal numérico inválido* |

|  |
| --- |
| **✅ Criterio de salida de la Fase 2**  El Lexer tokeniza correctamente un programa Golampi completo. Los símbolos inválidos se reportan con línea y columna. El análisis no se detiene al primer error. |

|  |
| --- |
| **FASE 3 — Análisis Sintáctico (ANTLRv4 Parser)**  *Verificar que la estructura del programa respeta la gramática* |

El análisis sintáctico verifica que la secuencia de tokens forma construcciones válidas según la gramática. ANTLR4 genera automáticamente el Parser y el árbol sintáctico concreto (CST). El Visitor recorrerá este árbol en las fases siguientes.

## **Tareas de implementación**

|  |  |  |  |
| --- | --- | --- | --- |
| **#** | **Tarea / Entregable** | **Prioridad** | **Criterio de éxito** |
| **1** | Generar el Parser y Visitor PHP con ANTLR4 desde el .g4 | **CRÍTICA** | *Archivos PHP generados sin errores* |
| **2** | Integrar Parser y Visitor en src/parser/ y src/visitor/ | **CRÍTICA** | *Importables desde el backend* |
| **3** | Ejecutar el Parser sobre el código fuente y obtener el árbol | **CRÍTICA** | *Árbol construido sin excepciones* |
| **4** | Implementar ErrorListener personalizado para capturar errores sintácticos | **CRÍTICA** | *Errores con línea/columna registrados* |
| **5** | Probar con código estructuralmente incorrecto (llaves sin cerrar, expr incompletas) | **ALTA** | *Errores detectados correctamente* |
| **6** | Verificar recuperación de errores: el parser continúa tras un error | **ALTA** | *Se detectan múltiples errores por archivo* |

## **Tipos de errores sintácticos a detectar**

|  |
| --- |
| **Errores estructurales fundamentales (no exhaustivo)**  ▸ Llave de cierre } faltante en función o bloque.  ▸ Expresión incompleta (ej: var x int32 = + ).  ▸ Uso de := fuera de una función (ámbito global).  ▸ Case sin expresión o sin colon en switch.  ▸ Return fuera de una función.  ▸ Parámetro de función sin tipo. |

|  |
| --- |
| **✅ Criterio de salida de la Fase 3**  El Parser construye el árbol sintáctico para un programa Golampi válido. Los programas malformados generan errores con línea y columna correctos. El Visitor base existe y puede recorrer el árbol. |

|  |
| --- |
| **FASE 4 — Análisis Semántico + Tabla de Símbolos**  *Verificar significado y construir el mapa de todos los identificadores* |

El análisis semántico valida el significado del programa: tipos correctos, variables declaradas antes de usarse, funciones con aridad correcta, scopes respetados. Se implementa como un Visitor PHP sobre el árbol de ANTLR4. Simultáneamente construye la tabla de símbolos.

## **4.1 Tabla de Símbolos**

La tabla de símbolos es un diccionario jerarquizado que almacena todos los identificadores del programa con sus atributos. Soporta scopes anidados (global, función, bloque, ciclo).

|  |  |  |  |
| --- | --- | --- | --- |
| **#** | **Tarea / Entregable** | **Prioridad** | **Criterio de éxito** |
| **1** | Diseñar la clase Environment (ámbito) con métodos: declare(), lookup(), currentScope | **CRÍTICA** | *Clase Environment funciona con pruebas unitarias* |
| **2** | Implementar pila de entornos: push (al entrar bloque), pop (al salir) | **CRÍTICA** | *Scopes anidados funcionan correctamente* |
| **3** | Almacenar para cada símbolo: nombre, tipo, ámbito, valor, línea, columna, categoría | **CRÍTICA** | *Todos los campos registrados* |
| **4** | Implementar hoisting de funciones: pre-scan del árbol antes del visitor principal | **ALTA** | *Funciones usables antes de declararse* |
| **5** | Detectar redeclaración de identificador en el mismo ámbito | **CRÍTICA** | *Error semántico reportado* |
| **6** | Detectar uso de variable no declarada | **CRÍTICA** | *Error semántico reportado con línea/columna* |

## **4.2 Validaciones Semánticas**

|  |  |  |  |
| --- | --- | --- | --- |
| **#** | **Tarea / Entregable** | **Prioridad** | **Criterio de éxito** |
| **1** | Compatibilidad de tipos en operaciones aritméticas (aplicar tablas del enunciado) | **CRÍTICA** | *Tipos resultantes correctos* |
| **2** | Compatibilidad de tipos en asignaciones (lhs y rhs deben ser compatibles) | **CRÍTICA** | *Error si tipos incompatibles* |
| **3** | Verificar que la condición de if/for/switch es de tipo bool | **CRÍTICA** | *Error si condición no es bool* |
| **4** | Validar número y tipos de argumentos en llamadas a funciones | **CRÍTICA** | *Error si aridad incorrecta* |
| **5** | Validar que return retorna el tipo correcto según la firma de la función | **CRÍTICA** | *Error si tipo de retorno incorrecto* |
| **6** | break y continue solo válidos dentro de for o switch | **ALTA** | *Error si están fuera de contexto* |
| **7** | Verificar índices de arreglo: expresión entera, no fuera de rango (si es constante) | **ALTA** | *Error en índices inválidos* |
| **8** | Operaciones sobre nil retornan nil y generan error semántico | **ALTA** | *nil propagado correctamente* |
| **9** | Validar tipos de operadores lógicos: && y || solo con bool | **CRÍTICA** | *Error si operandos no son bool* |
| **10** | Validar funciones built-in: fmt.Println, len, now, substr, typeOf | **ALTA** | *Built-ins resueltos semánticamente* |

## **4.3 Tipos de errores semánticos**

|  |  |  |
| --- | --- | --- |
| **Error** | **Código que lo produce** | **Descripción** |
| **Variable no declarada** | fmt.Println(z) | *z no fue declarada en ningún ámbito accesible* |
| **Redeclaración en mismo ámbito** | var x int32 var x int32 | *x ya existe en este scope* |
| **Tipo incompatible en asignación** | var x int32 = "hola" | *No se puede asignar string a int32* |
| **Operación inválida entre tipos** | var s string = "a" - "b" | *Resta no definida para string* |
| **Condición no booleana** | if 5 + 3 { } | *Se esperaba bool, se obtuvo int32* |
| **Return con tipo incorrecto** | func f() int32 { return true } | *Se esperaba int32, se retorna bool* |
| **Aridad incorrecta** | suma(1, 2, 3) con func suma(a,b int32) | *suma espera 2 argumentos, recibió 3* |

|  |
| --- |
| **✅ Criterio de salida de la Fase 4**  El Visitor semántico valida tipos, scopes y aridad. La tabla de símbolos contiene todos los identificadores con sus atributos. Los errores semánticos se reportan sin detener el análisis. |

|  |
| --- |
| **FASE 5 — Generación de Código Ensamblador ARM64**  *Traducir el programa Golampi a instrucciones AArch64 reales* |

Esta es la fase más compleja del compilador. El Visitor de generación de código traduce cada construcción del lenguaje Golampi a instrucciones ARM64 (AArch64), produciendo un archivo .s listo para ser ensamblado.

## **5.1 Modelo de Memoria**

|  |  |
| --- | --- |
| **STACK** | **HEAP** |
| • Variables locales  • Parámetros de función  • Direcciones de retorno (x30)  • Registros preservados (x19-x28) | • Cadenas de texto (strings)  • Arreglos dinámicos |

## **5.2 Convención de llamadas AArch64**

|  |
| --- |
| **Registros clave — respetar SIEMPRE esta convención**  ▸ x0–x7: primeros 8 parámetros de función / valor de retorno en x0  ▸ x8–x18: registros temporales (caller-saved, pueden modificarse libremente)  ▸ x19–x28: registros preservados (callee-saved, guardar/restaurar si se usan)  ▸ x29 (fp): frame pointer — base del stack frame actual  ▸ x30 (lr): link register — dirección de retorno (guardar con stp antes de llamar)  ▸ sp: stack pointer — siempre alineado a 16 bytes  ▸ xzr/wzr: registro cero (lectura siempre 0, escritura descartada) |

## **5.3 Tareas de implementación por construcción**

|  |  |  |  |
| --- | --- | --- | --- |
| **#** | **Tarea / Entregable** | **Prioridad** | **Criterio de éxito** |
| **1** | Prólogo y epílogo de función: reservar/liberar stack frame, guardar/restaurar x29 y x30 | **CRÍTICA** | *Funciones generan push/pop correctos* |
| **2** | Declaración de variables: asignar offset en stack, generar str/ldr | **CRÍTICA** | *Variables accesibles por offset* |
| **3** | Expresiones aritméticas: add, sub, mul, sdiv, msub (módulo) | **CRÍTICA** | *Operaciones generan código correcto* |
| **4** | Comparaciones: cmp + flags NZCV | **CRÍTICA** | *Comparaciones correctas* |
| **5** | Sentencia if/else: etiquetas, b.cond para salto condicional | **CRÍTICA** | *if/else genera saltos correctos* |
| **6** | Sentencia for (3 variantes): etiquetas de inicio, fin, continue | **CRÍTICA** | *Bucles generan código correcto* |
| **7** | Sentencia switch: comparaciones sucesivas con etiquetas por caso | **ALTA** | *switch genera saltos correctos* |
| **8** | Llamadas a función: pasar args en x0-x7, bl nombre\_funcion, recuperar retorno | **CRÍTICA** | *Llamadas generan bl correcto* |
| **9** | Return: mover valor a x0 (o x0-x1 si múltiple retorno), ldp x29/x30, ret | **CRÍTICA** | *Return restaura registros y retorna* |
| **10** | fmt.Println: generar syscall write (x8=64) para cada tipo de dato | **CRÍTICA** | *println imprime correctamente* |
| **11** | Arreglos: calcular offset base + índice \* tamaño\_elemento | **ALTA** | *Acceso a arreglos correcto* |
| **12** | Strings en .data: etiqueta .ascii, adrp + add para obtener puntero | **ALTA** | *Strings referenciados correctamente* |
| **13** | Operadores lógicos con corto-circuito: cbnz/cbz para evitar evaluar 2do operando | **ALTA** | *Corto-circuito implementado* |
| **14** | break/continue: salto a etiqueta de fin/inicio del bucle actual | **ALTA** | *Saltos correctos en bucles anidados* |
| **15** | Punto flotante: registros s0-s31, instrucciones fadd, fsub, fmul, fdiv | **ALTA** | *Operaciones float32 correctas* |

|  |
| --- |
| **✅ Criterio de salida de la Fase 5**  El compilador genera un archivo .s válido para el ejemplo del enunciado (if/else con fmt.Println). El archivo puede ser ensamblado sin errores por aarch64-linux-gnu-as. |

|  |
| --- |
| **FASE 6 — Ensamblaje, Enlace y Ejecución con QEMU**  *Del código ensamblador al binario ejecutable* |

Una vez generado el archivo .s, el compilador lo ensambla, lo enlaza y lo ejecuta automáticamente mediante QEMU (emulador ARM64). El resultado se muestra en la consola de la GUI.

## **Flujo de ejecución**

|  |  |  |  |
| --- | --- | --- | --- |
| **#** | **Tarea / Entregable** | **Prioridad** | **Criterio de éxito** |
| **1** | Escribir el archivo .s generado en output/programa.s (desde PHP) | **CRÍTICA** | *Archivo .s escrito en disco* |
| **2** | Ejecutar: aarch64-linux-gnu-as output/programa.s -o output/programa.o | **CRÍTICA** | *Objeto generado sin errores* |
| **3** | Ejecutar: aarch64-linux-gnu-ld output/programa.o -o output/programa | **CRÍTICA** | *Binario generado sin errores* |
| **4** | Ejecutar: qemu-aarch64 output/programa y capturar stdout/stderr | **CRÍTICA** | *Salida capturada en PHP* |
| **5** | Retornar la salida capturada al frontend como JSON | **ALTA** | *Frontend muestra la salida* |
| **6** | Manejar errores de ensamblado/enlace: capturar stderr y reportarlo | **ALTA** | *Errores de as/ld reportados* |
| **7** | Timeout de ejecución: matar proceso si excede 5 segundos (bucles infinitos) | **ALTA** | *No hay cuelgues en servidor* |

|  |
| --- |
| **✅ Criterio de salida de la Fase 6**  El programa Golampi de ejemplo (if/else con fmt.Println) compila, ensambla, enlaza y ejecuta, mostrando el resultado correcto en la consola de la GUI. |

|  |
| --- |
| **FASE 7 — Interfaz Gráfica de Usuario (GUI)**  *La cara visible del compilador — desarrollar en paralelo desde la Fase 4* |

La GUI es un componente OBLIGATORIO. Sin ella, el proyecto no será calificado. Debe construirse con HTML, CSS y JavaScript puro (frameworks opcionales). Toda la lógica de compilación permanece en el backend.

## **Componentes obligatorios**

|  |  |  |  |
| --- | --- | --- | --- |
| **#** | **Tarea / Entregable** | **Prioridad** | **Criterio de éxito** |
| **1** | Barra de acciones: botones Nuevo/Limpiar, Cargar archivo, Guardar código, Compilar, Limpiar consola | **CRÍTICA** | *Todos los botones funcionales* |
| **2** | Editor de código: textarea multilínea que soporta código Golampi | **CRÍTICA** | *Código enviado correctamente al backend* |
| **3** | Consola de salida: muestra el ARM64 generado (éxito) o los errores (fallo) | **CRÍTICA** | *Salida visible y diferenciada* |
| **4** | Panel de reportes: botones Descargar errores, Descargar tabla de símbolos, Descargar ARM64 | **CRÍTICA** | *Descargas funcionan* |
| **5** | Comunicación AJAX con el backend PHP (Fetch API o XMLHttpRequest) | **CRÍTICA** | *Requests sin recargar página* |
| **6** | Feedback visual: loader durante compilación, colores para éxito/error | **ALTA** | *UX clara para el usuario* |
| **7** | Carga de archivo .golampi desde el disco local al editor | **ALTA** | *FileReader API funciona* |

|  |
| --- |
| **✅ Criterio de salida de la Fase 7**  La GUI permite escribir, compilar y ver resultados sin recargar la página. Los reportes son descargables. La interfaz es usable y clara. |

|  |
| --- |
| **FASE 8 — Reportes: Errores y Tabla de Símbolos**  *Artefactos formales del compilador — obligatorios en TODOS los casos* |

Los reportes deben generarse siempre, independientemente de si la compilación fue exitosa o fallida. Son evidencia del funcionamiento interno del compilador.

## **8.1 Reporte de Errores**

Tabla tabulada con todos los errores detectados en las tres fases:

|  |  |  |  |  |
| --- | --- | --- | --- | --- |
| **#** | **Tipo** | **Descripción** | **Línea** | **Columna** |
| 1 | **Léxico** | Símbolo no reconocido: @ | 12 | 8 |
| 2 | **Sintáctico** | Se esperaba '}' al final del bloque | 25 | 14 |
| 3 | **Semántico** | Variable 'x' no declarada en el ámbito actual | 40 | 5 |
| 4 | **Semántico** | Identificador 'y' ya ha sido declarado | 45 | 2 |

## **8.2 Reporte de Tabla de Símbolos**

|  |  |  |  |  |  |  |
| --- | --- | --- | --- | --- | --- | --- |
| **Identificador** | **Tipo** | **Ámbito** | **Categoría** | **Valor** | **Línea** | **Col** |
| **suma** | función | global | función | — | 1 | 1 |
| **a** | int32 | suma | parámetro | — | 1 | 15 |
| **b** | int32 | suma | parámetro | — | 1 | 23 |
| **main** | función | global | función | — | 5 | 1 |
| **resultado** | int32 | main | variable | 7 | 7 | 5 |

|  |
| --- |
| **✅ Criterio de salida de la Fase 8**  Ambos reportes se generan siempre. Son descargables desde la GUI. La tabla de símbolos refleja el estado real del análisis. El reporte de errores incluye los tres tipos de errores. |

|  |
| --- |
| **FASE 9 — Documentación y Manual de Usuario**  *Entregable formal que evidencia el diseño e implementación del compilador* |

|  |  |  |  |
| --- | --- | --- | --- |
| **#** | **Tarea / Entregable** | **Prioridad** | **Criterio de éxito** |
| **1** | docs/gramatica.md: gramática formal completa en formato EBNF/ANTLR4 | **CRÍTICA** | *Gramática documentada y legible* |
| **2** | docs/diagrama-clases.md: diagrama UML de las clases del compilador | **ALTA** | *Diagrama correcto y actualizado* |
| **3** | docs/flujo-tabla-simbolos.md: diagrama de flujo del proceso de tabla de símbolos | **ALTA** | *Flujo claro y correcto* |
| **4** | docs/manual-usuario.md: instalación, uso de la GUI, interpretación de reportes, capturas | **CRÍTICA** | *Manual completo y funcional* |
| **5** | README.md: descripción del proyecto, requisitos, instalación rápida, estructura | **ALTA** | *README profesional en GitHub* |
| **6** | tests/: al menos 10 casos de prueba .golampi con salida esperada documentada | **ALTA** | *Casos de prueba documentados* |

# **2. Cronograma de Desarrollo**

Plan de 6 semanas para completar el proyecto antes del 29 de abril de 2026. Las fechas son orientativas; ajústalas según tu avance real. Las fases marcadas en azul se desarrollan en paralelo.

|  |
| --- |
| **Semana 1** *13 – 19 Abr* |
| **[Fase 0]** Configurar entorno (PHP, Java, ANTLR4, QEMU, Git) |
| **[Fase 1]** Diseñar gramática .g4 completa — tokens y reglas sintácticas |

|  |
| --- |
| **Semana 2** *20 – 22 Abr* |
| **[Fase 1]** Finalizar gramática, probar con grun |
| **[Fase 2]** Integrar Lexer PHP, probar tokenización y errores léxicos |
| **[Fase 3]** Integrar Parser PHP, verificar árbol sintáctico |

|  |
| --- |
| **Semana 3** *23 – 24 Abr* |
| **[Fase 4]** Tabla de símbolos, entornos, hoisting, validaciones semánticas |
| **[Fase 7]** Estructura HTML base + comunicación AJAX con backend (paralelo) |

|  |
| --- |
| **Semana 4** *25 – 26 Abr* |
| **[Fase 4]** Terminar validaciones semánticas + reporte de errores |
| **[Fase 5]** Iniciar generación ARM64: variables, aritmética, if/else |
| **[Fase 8]** Generar reporte de tabla de símbolos (paralelo) |

|  |
| --- |
| **Semana 5** *27 – 28 Abr* |
| **[Fase 5]** Completar ARM64: for, switch, funciones, arreglos, built-ins |
| **[Fase 6]** Integrar ensamblaje y ejecución QEMU |
| **[Fase 7]** Completar GUI: panel de reportes, descargas |

|  |
| --- |
| **Semana 6** *29 Abr* |
| **[Fase 9]** Documentación completa, manual de usuario, casos de prueba |
| **[Todos]** Pruebas finales e integración completa |

# **3. Checklist Final de Calificación**

Verifica cada punto antes de entregar. El proyecto no será calificado si falta alguno de los ítems marcados como OBLIGATORIO.

|  |  |  |
| --- | --- | --- |
| ☐ | **OBL** | Editor de código: crear, abrir, editar y guardar archivos |

|  |  |  |
| --- | --- | --- |
| ☐ | **OBL** | Análisis léxico funcional: tokenización correcta del lenguaje Golampi |

|  |  |  |
| --- | --- | --- |
| ☐ | **OBL** | Análisis sintáctico funcional: árbol construido, errores reportados |

|  |  |  |
| --- | --- | --- |
| ☐ | **OBL** | Análisis semántico: validación de tipos, scopes y declaraciones |

|  |  |  |
| --- | --- | --- |
| ☐ | **OBL** | Tabla de símbolos completa con todos los atributos requeridos |

|  |  |  |
| --- | --- | --- |
| ☐ | **OBL** | Reporte de errores (léxicos + sintácticos + semánticos) descargable |

|  |  |  |
| --- | --- | --- |
| ☐ | **OBL** | Generación de código ARM64 (.s) con operaciones aritméticas, lógicas y tipos |

|  |  |  |
| --- | --- | --- |
| ☐ | **OBL** | GUI visible que muestra el proceso completo de compilación |

|  |  |  |
| --- | --- | --- |
| ☐ | **OBL** | fmt.Println funcional (mínimo en todos los archivos de calificación) |

|  |  |  |
| --- | --- | --- |
| ☐ | **OBL** | Auxiliar agregado al repositorio GitHub (AllVides / DiegoCali / rubenralda) |

|  |  |  |
| --- | --- | --- |
| ☐ | **OBL** | Repositorio Git organizado con todo el código fuente |

|  |  |  |
| --- | --- | --- |
| ☐ | **ALTA** | Ejecución via QEMU del binario ARM64 generado |

|  |  |  |
| --- | --- | --- |
| ☐ | **ALTA** | Sentencias if/else, for (3 variantes), switch implementadas |

|  |  |  |
| --- | --- | --- |
| ☐ | **ALTA** | Funciones con múltiples valores de retorno |

|  |  |  |
| --- | --- | --- |
| ☐ | **ALTA** | Arreglos simples y multidimensionales |

|  |  |  |
| --- | --- | --- |
| ☐ | **ALTA** | Funciones built-in: len, now, substr, typeOf |

|  |  |  |
| --- | --- | --- |
| ☐ | **ALTA** | Paso por referencia mediante punteros (& y \*) |

|  |  |  |
| --- | --- | --- |
| ☐ | **ALTA** | Documentación Markdown: gramática, diagramas, flujo |

|  |  |  |
| --- | --- | --- |
| ☐ | **ALTA** | Manual de usuario con capturas de pantalla y ejemplos |

|  |  |  |
| --- | --- | --- |
| ☐ | **ALTA** | Al menos 10 casos de prueba documentados con salida esperada |

|  |
| --- |
| **📌 Nota importante sobre el mínimo obligatorio**  El enunciado indica explícitamente: 'Realizar todas las operaciones aritméticas, lógicas, declaración de  variables con todos los tipos, función de imprimir en consola, ya que será lo mínimo en todos los archivos  de entrada de calificación que se va a utilizar.'  Esto significa que si fmt.Println o las operaciones básicas no funcionan, TODOS los casos de prueba fallarán. |