<?php
require 'vendor/autoload.php';

$compiler = new \App\Compiler();

// Nuestro código de prueba
$code = <<<'GOLAMPI'
func main() {
    // Ciclo clásico que cuenta del 1 al 3
    for i := 1; i <= 3; i = i + 1 {
        fmt.Println(i)
    }
    
    // Demostrando que el ciclo terminó
    fmt.Println(9)
}
GOLAMPI;

echo "=== Compilando Golampi a ARM64 ===" . PHP_EOL;
$result = $compiler->compile($code);

if ($result['success']) {
    echo "\n[ÉXITO] Compilación terminada sin errores.\n";
    
    // Aquí cumplimos la Fase 6: PHP escribe el archivo
    $outputPath = __DIR__ . '/output/programa.s';
    
    // Asegurarnos de que la carpeta existe
    if (!is_dir(__DIR__ . '/output')) {
        mkdir(__DIR__ . '/output', 0777, true);
    }
    
    file_put_contents($outputPath, $result['assembly']);
    echo "Archivo ensamblador guardado exitosamente en: output/programa.s\n";
    
} else {
    echo "\n[FALLO] Se encontraron errores:\n";
    print_r($result['errors']);
}