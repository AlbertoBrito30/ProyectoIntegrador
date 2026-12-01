<?php
$conection = new mysqli("localhost", "proyecto_desarrollo", "", "lets_go_vet");
    if ($conection->connect_error) {
        die("Error de conexión: " . $conection->connect_error);
    }
    $conection->set_charset("utf8mb4");

    function consulta(string $consulta, string $tipos ,mixed ...$params ): mysqli_result|bool {
    global $conection;
    $stmt = $conection->prepare($consulta);
    $stmt->bind_param($tipos, ...$params);
    
    $exito = $stmt->execute();
    $res = $stmt->get_result();
    $stmt->close();

    return $res !== false ? $res : $exito;
}

function consultaYVolver(string $consulta, string $tipos = "", mixed ...$params): void {
    consulta($consulta, $tipos, ...$params);
    $paginaAnterior = $_SERVER['HTTP_REFERER'] ?? 'index.php';
    header("Location: " . $paginaAnterior);
    exit();
}

?>