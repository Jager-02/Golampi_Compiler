<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

require_once __DIR__ . '/../vendor/autoload.php';

// ─── Leer payload ─────────────────────────────────────────────────────────────
$payload    = (string) file_get_contents('php://input');
$data       = json_decode($payload, true);
$sourceCode = (string) ($data['code'] ?? '');

if ($sourceCode === '') {
    echo json_encode(['success' => false, 'errors' => [['type' => 'API', 'line' => 0, 'column' => 0, 'message' => 'No se recibió código fuente.']], 'symbols' => [], 'assembly' => '', 'qemuOutput' => '']);
    exit;
}

// ─── Compilar ─────────────────────────────────────────────────────────────────
$compiler = new \App\Compiler();
$result   = $compiler->compile($sourceCode);

// ─── Aplanar símbolos (evitar recursión por $previous) ───────────────────────
$flatSymbols = [];

$collectSymbols = function (\App\Semantic\Environment $env) use (&$flatSymbols, &$collectSymbols): void {
    foreach ($env->getAllSymbols() as $symbol) {
        $flatSymbols[] = [
            'nombre'   => $symbol->name,
            'tipo'     => $symbol->type,
            'ambito'   => $symbol->scopeName,
            'categoria'=> $symbol->category,
            'valor'    => $symbol->value,
            'linea'    => $symbol->line,
            'columna'  => $symbol->column,
        ];
    }
};

$collectSymbols($result['symbols']);

// ─── Fase 5: Ensamblado y ejecución con QEMU ─────────────────────────────────
$qemuOutput = '';

if ($result['success']) {
    $assemblyPath = __DIR__ . '/../output/programa.s';
    $objectPath   = __DIR__ . '/../output/programa.o';
    $binaryPath   = __DIR__ . '/../output/programa';

    file_put_contents($assemblyPath, $result['assembly']);

    $asmOut = shell_exec("aarch64-linux-gnu-as " . escapeshellarg($assemblyPath) . " -o " . escapeshellarg($objectPath) . " 2>&1");
    $ldOut  = shell_exec("aarch64-linux-gnu-ld "  . escapeshellarg($objectPath)  . " -o " . escapeshellarg($binaryPath)  . " 2>&1");

    if (!empty(trim((string) $asmOut)) || !empty(trim((string) $ldOut))) {
        $qemuOutput = "Error de ensamblado/enlazado:\n" . $asmOut . $ldOut;
    } else {
        $qemuOutput = (string) shell_exec("timeout 5 qemu-aarch64 " . escapeshellarg($binaryPath) . " 2>&1");
    }
}

// ─── Respuesta ────────────────────────────────────────────────────────────────
echo json_encode([
    'success'    => $result['success'],
    'errors'     => $result['errors'],
    'symbols'    => $flatSymbols,
    'assembly'   => $result['assembly'],
    'qemuOutput' => $qemuOutput,
], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
