# Gramática Formal del Lenguaje Golampi

Documento de referencia extraído de `grammar/Golampi.g4`.
Notación usada: **EBNF extendida** — `?` opcional, `*` cero o más, `+` uno o más, `|` alternativa, `( )` agrupación.

---

## 1. Estructura General

```ebnf
programa ::= declaración* EOF

declaración ::= declVar
              | declConst
              | declFunc
```

Un programa Golampi es una secuencia de declaraciones globales (variables, constantes y funciones). No existe `package main`; la función de entrada es simplemente `func main()`.

---

## 2. Declaraciones

### 2.1 Variables

```ebnf
declVar ::= 'var' listaId tipo ( '=' listaExpr )?
```

Ejemplos:
```golampi
var x int32
var a, b int32 = 1, 2
var msg string = "hola"
var arr [5]int32
```

### 2.2 Constantes

```ebnf
declConst ::= 'const' ID tipo '=' expr
```

Ejemplos:
```golampi
const MAX int32 = 100
const PI float32 = 3.14159
```

### 2.3 Funciones

```ebnf
declFunc ::= 'func' ID '(' parámetros? ')' listaTipos? bloque

parámetros ::= parámetro ( ',' parámetro )*
parámetro  ::= listaId tipo

listaTipos ::= tipo
             | '(' tipo ( ',' tipo )* ')'
```

Ejemplos:
```golampi
func main() { }

func suma(a, b int32) int32 {
    return a + b
}

func divMod(a, b int32) (int32, int32) {
    return a / b, a % b
}
```

> **Regla:** La función `main` no lleva parámetros ni tipo de retorno. Debe existir exactamente una función `main`.

---

## 3. Tipos de Datos

```ebnf
tipo ::= 'int32'
       | 'float32'
       | 'bool'
       | 'rune'
       | 'string'
       | '[' expr ']' tipo        -- arreglo de tamaño fijo
       | '*' tipo                 -- puntero
```

| Tipo | Descripción | Ejemplo de literal |
|---|---|---|
| `int32` | Entero de 32 bits | `42`, `-7` |
| `float32` | Flotante de 32 bits | `3.14`, `0.5` |
| `bool` | Booleano | `true`, `false` |
| `rune` | Carácter (valor ASCII) | `'A'`, `'z'` |
| `string` | Cadena de texto | `"hola mundo"` |
| `[N]T` | Arreglo de N elementos de tipo T | `[3]int32` |
| `*T` | Puntero al tipo T | `*int32` |

---

## 4. Bloques y Sentencias

```ebnf
bloque    ::= '{' sentencia* '}'

sentencia ::= declVar
            | declCorta
            | declConst
            | sentIf
            | sentSwitch
            | sentFor
            | sentTransfer
            | sentExpr
            | bloque
```

### 4.1 Declaración Corta

```ebnf
declCorta ::= listaId ':=' listaExpr
```

```golampi
x := 42
a, b := 1, 2
```

> **Regla:** La declaración corta (`:=`) **solo es válida dentro de funciones**, nunca en el ámbito global.

### 4.2 Sentencia `if`

```ebnf
sentIf ::= 'if' expr bloque ( 'else' ( sentIf | bloque ) )?
```

```golampi
if x > 0 {
    fmt.Println(x)
} else if x == 0 {
    fmt.Println(0)
} else {
    fmt.Println(-1)
}
```

> **Regla:** La condición **no lleva paréntesis** alrededor de la expresión.

### 4.3 Sentencia `switch`

```ebnf
sentSwitch    ::= 'switch' expr? '{' cláusulaCase* cláusulaDefault? '}'
cláusulaCase  ::= 'case' listaExpr ':' sentencia*
cláusulaDefault ::= 'default' ':' sentencia*
```

```golampi
switch opcion {
case 1:
    fmt.Println("uno")
case 2, 3:
    fmt.Println("dos o tres")
default:
    fmt.Println("otro")
}
```

### 4.4 Sentencia `for`

El `for` tiene tres variantes:

```ebnf
sentFor   ::= 'for' ( cláusulaFor | expr )? bloque

cláusulaFor ::= ( declCorta | sentExpr )? ';' expr? ';' sentExpr?
```

**Variante 1 — clásico (init; cond; post):**
```golampi
for i := 0; i < 10; i++ {
    fmt.Println(i)
}
```

**Variante 2 — tipo while (solo condición):**
```golampi
for x > 0 {
    x = x - 1
}
```

**Variante 3 — infinito:**
```golampi
for {
    // se sale con break
    break
}
```

### 4.5 Sentencias de Transferencia

```ebnf
sentTransfer ::= 'return' listaExpr?
               | 'break'
               | 'continue'
```

- `break` y `continue` solo son válidos dentro de ciclos `for` o `switch`.
- `return` sin expresión es válido en funciones sin tipo de retorno (`void`).

### 4.6 Sentencia de Expresión (Asignación)

```ebnf
sentExpr ::= expr ( opAsignación expr )?

opAsignación ::= '=' | '+=' | '-=' | '*=' | '/='
```

```golampi
x = 10
x += 5
arr[0] = 99
*p = 42
```

---

## 5. Expresiones

Las expresiones tienen precedencia ascendente (mayor prioridad listada al final):

```ebnf
expr ::= expr '.' ID                      -- acceso a miembro (pkg.Func)
       | expr '(' listaExpr? ')'          -- llamada a función
       | expr '[' expr ']'                -- acceso a arreglo
       | opUnario expr                    -- expresión unaria
       | expr ( '*' | '/' | '%' ) expr   -- multiplicativa
       | expr ( '+' | '-' ) expr          -- aditiva
       | expr ( '<' | '<=' | '>' | '>=' ) expr  -- relacional
       | expr ( '==' | '!=' ) expr        -- igualdad
       | expr '&&' expr                   -- AND lógico (corto-circuito)
       | expr '||' expr                   -- OR lógico (corto-circuito)
       | '(' expr ')'                     -- agrupación
       | ID ( '++' | '--' )?              -- identificador con inc/dec
       | literal

opUnario ::= '!' | '-' | '*' | '&'

literal ::= INT_LIT | FLOAT_LIT | STRING_LIT | RUNE_LIT | 'true' | 'false' | 'nil'
```

### Tabla de Operadores

| Precedencia | Operadores | Asociatividad |
|---|---|---|
| 7 (mayor) | `.` `()` `[]` | izquierda |
| 6 | `!` `-` `*` `&` (unarios) | derecha |
| 5 | `*` `/` `%` | izquierda |
| 4 | `+` `-` | izquierda |
| 3 | `<` `<=` `>` `>=` | izquierda |
| 2 | `==` `!=` | izquierda |
| 1 | `&&` | izquierda (corto-circuito) |
| 0 (menor) | `\|\|` | izquierda (corto-circuito) |

---

## 6. Reglas de Cortocircuito

| Expresión | Comportamiento |
|---|---|
| `A && B` | Si `A` es `false`, `B` **no se evalúa**; resultado = `false` |
| `A \|\| B` | Si `A` es `true`, `B` **no se evalúa**; resultado = `true` |

---

## 7. Literales

```ebnf
INT_LIT    ::= [0-9]+
FLOAT_LIT  ::= [0-9]+ '.' [0-9]+
STRING_LIT ::= '"' <cualquier carácter excepto " \n \r>* '"'
RUNE_LIT   ::= '\'' <cualquier carácter> '\''
```

---

## 8. Identificadores y Palabras Reservadas

```ebnf
ID ::= [a-zA-Z_] [a-zA-Z0-9_]*
```

Palabras reservadas (no pueden usarse como identificadores):

```
var    const   func    if      else    for
switch case    default return  break   continue
nil    true    false   int32   float32 bool
rune   string
```

---

## 9. Comentarios

```ebnf
comentarioLinea ::= '//' <hasta fin de línea>
comentarioBloque ::= '/*' <cualquier contenido> '*/'
```

Los comentarios son ignorados por el compilador y no generan tokens.

---

## 10. Funciones Nativas

Las siguientes funciones están predefinidas y no requieren declaración:

| Firma | Descripción |
|---|---|
| `fmt.Println(expr)` | Imprime una expresión en stdout con `\n` |
| `len(arr)` | Retorna el tamaño de un arreglo como `int32` |
| `now()` | Retorna la fecha/hora actual como `string` |
| `substr(s string, inicio int32, largo int32)` | Subcadena de un string |
| `typeOf(expr)` | Retorna el nombre del tipo como `string` |
