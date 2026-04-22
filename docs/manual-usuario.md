# Manual de Usuario — Compilador Golampi

## Índice

1. [Requisitos previos](#requisitos-previos)
2. [Iniciar el servidor](#iniciar-el-servidor)
3. [Descripción de la interfaz](#descripción-de-la-interfaz)
4. [Flujo de trabajo paso a paso](#flujo-de-trabajo-paso-a-paso)
5. [Botones de la barra de herramientas](#botones-de-la-barra-de-herramientas)
6. [Panel de reportes](#panel-de-reportes)
7. [Interpretación de la consola de salida](#interpretación-de-la-consola-de-salida)
8. [Ejemplos de código](#ejemplos-de-código)
9. [Errores frecuentes](#errores-frecuentes)

---

## Requisitos previos

Antes de usar la interfaz, asegúrese de tener instalados:

- PHP 8.x
- `aarch64-linux-gnu-as` y `aarch64-linux-gnu-ld` (binutils para ARM64)
- `qemu-aarch64` (emulador ARM64)
- Dependencias Composer instaladas (`composer install`)

---

## Iniciar el servidor

Desde la raíz del proyecto, ejecute:

```bash
php -S localhost:8000 -t public/
```

Luego abra su navegador en: **http://localhost:8000**

---

## Descripción de la interfaz

La interfaz es una aplicación de página única (SPA) dividida en tres zonas:

```
┌──────────────────────────────────────────────────────────┐
│  BARRA DE HERRAMIENTAS (Nuevo / Cargar / Guardar /        │
│                         Compilar / Limpiar consola)       │
├────────────────────────────────────┬─────────────────────┤
│                                    │                     │
│         EDITOR DE CÓDIGO           │  PANEL DE REPORTES  │
│         (zona de escritura)        │  - Errores (.html)  │
│                                    │  - Símbolos (.html) │
├────────────────────────────────────│  - ARM64 (.s)       │
│       CONSOLA DE SALIDA            │                     │
│       (resultados / errores)       │                     │
└────────────────────────────────────┴─────────────────────┘
│  BARRA DE ESTADO (línea informativa inferior)             │
└──────────────────────────────────────────────────────────┘
```

---

## Flujo de trabajo paso a paso

### Paso 1 — Escribir o cargar código

Escriba su programa Golampi directamente en el **Editor de Código** (panel izquierdo superior), o cargue un archivo existente con el botón **Cargar**.

```golampi
func main() {
    x := 10
    fmt.Println(x)
}
```

### Paso 2 — Compilar

Haga clic en el botón verde **Compilar**. La barra de estado mostrará un indicador de progreso mientras el backend realiza las cuatro fases:

1. Análisis léxico (tokenización)
2. Análisis sintáctico (árbol de parseo)
3. Análisis semántico (tabla de símbolos y validación de tipos)
4. Generación de código ARM64 + ensamblado + ejecución QEMU

### Paso 3 — Revisar la salida

La **Consola de Salida** mostrará el resultado:

- Si la compilación fue **exitosa**: la salida estándar del programa ejecutado por QEMU.
- Si hubo **errores**: la lista de errores con tipo (Léxico / Sintáctico / Semántico), línea y columna.

### Paso 4 — Descargar reportes (opcional)

Utilice el **Panel de Reportes** para descargar artefactos de la compilación.

---

## Botones de la barra de herramientas

| Botón | Función |
|---|---|
| **Nuevo** | Limpia el editor y la consola. Útil para comenzar un programa desde cero. |
| **Cargar** | Abre el explorador de archivos del sistema operativo para cargar un archivo `.golampi`, `.go` o `.txt`. El contenido reemplaza al actual en el editor. |
| **Guardar** | Descarga el código actual del editor como un archivo `programa.golampi` en la carpeta de descargas del navegador. |
| **Compilar** | Envía el código al backend PHP mediante una petición HTTP POST. El backend ejecuta el pipeline completo (Léxico → Sintáctico → Semántico → ARM64 → QEMU) y devuelve JSON con el resultado. |
| **Limpiar consola** | Borra únicamente el contenido de la consola de salida sin afectar el editor. |

---

## Panel de reportes

Los tres botones del panel lateral generan archivos descargables. **Solo están disponibles después de hacer clic en Compilar al menos una vez.**

### Errores (.html)

Descarga un reporte HTML con tabla de todos los errores detectados en cualquiera de las tres fases de análisis:

| Columna | Descripción |
|---|---|
| # | Número de error en la lista |
| Tipo | `Léxico`, `Sintáctico` o `Semántico` |
| Línea | Número de línea en el código fuente |
| Columna | Posición de columna donde ocurrió el error |
| Mensaje | Descripción legible del problema |

Este reporte se genera **siempre**, incluso si la compilación fue exitosa (la tabla aparecerá vacía con el mensaje "Sin errores").

### Símbolos (.html)

Descarga un reporte HTML con la **Tabla de Símbolos** completa, construida durante el análisis semántico:

| Columna | Descripción |
|---|---|
| # | Índice en la tabla |
| Nombre | Identificador tal como aparece en el fuente |
| Tipo | Tipo de dato (`int32`, `float32`, `bool`, etc.) |
| Ámbito | Scope donde fue declarado (`global`, nombre de función, `block`) |
| Categoría | `variable`, `constante`, `parámetro` o `funcion` |
| Valor | Valor inicial si fue declarado con uno (o `—`) |
| Línea / Columna | Posición de la declaración |

### ARM64 (.s)

Descarga el **código ensamblador ARM64** generado por el compilador (el contenido del archivo `output/programa.s`). Solo está disponible si la compilación fue exitosa (sin errores léxicos, sintácticos ni semánticos). Este archivo puede ensamblarse manualmente con:

```bash
aarch64-linux-gnu-as programa.s -o programa.o
aarch64-linux-gnu-ld programa.o -o programa
qemu-aarch64 programa
```

---

## Interpretación de la consola de salida

### Compilación exitosa

```
=== Salida del programa ===
42
Hola Golampi
```

La sección "Salida del programa" muestra exactamente lo que imprimió el binario ARM64 al ejecutarse bajo QEMU. Cada llamada a `fmt.Println` genera una línea de salida.

### Compilación con errores

```
=== Errores de compilación ===

[1] [Semántico] Línea 5, Col 4: Variable 'z' no declarada.
[2] [Semántico] Línea 8, Col 12: Tipo incompatible: se declaró 'int32' pero la expresión es 'string'.
```

El análisis es **acumulativo**: el compilador no se detiene al primer error sino que reporta todos los errores encontrados en el análisis léxico, luego los sintácticos y finalmente los semánticos. La generación de código ARM64 **no se ejecuta** si existen errores.

### Error de ensamblado / enlazado

```
Error de ensamblado/enlazado:
programa.s:45: Error: ...
```

Si el código ARM64 generado contiene instrucciones inválidas, `aarch64-linux-gnu-as` o `ld` reportarán el error aquí. Esto indica un bug en el compilador, no en el código fuente del usuario.

---

## Ejemplos de código

### Ejemplo 1 — Básico

```golampi
func main() {
    var x int32 = 100
    y := x * 2
    fmt.Println(y)
    fmt.Println("Resultado calculado")
}
```

### Ejemplo 2 — Condicional

```golampi
func main() {
    nota := 85

    if nota >= 61 {
        fmt.Println(1)
    } else {
        fmt.Println(0)
    }
}
```

### Ejemplo 3 — Ciclo

```golampi
func main() {
    for i := 0; i < 5; i++ {
        fmt.Println(i)
    }
}
```

---

## Errores frecuentes

| Síntoma | Causa probable | Solución |
|---|---|---|
| "El editor está vacío" | Se hizo clic en Compilar con el editor en blanco | Escribir o cargar código primero |
| "Error de red" en la consola | El servidor PHP no está corriendo | Ejecutar `php -S localhost:8000 -t public/` |
| "No hay código ensamblador" al descargar ARM64 | La compilación falló con errores | Corregir los errores reportados y recompilar |
| La consola no muestra nada tras compilar | El programa compiló pero no llama a `fmt.Println` | Agregar llamadas de impresión |
| Timeout (programa se cuelga) | El programa tiene un ciclo infinito | Agregar condición de salida al ciclo |
