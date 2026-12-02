<?php

require_once __DIR__ . '/conectionDB.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['carrito'])) {
    $_SESSION['carrito'] = [];
}

$accion = $_POST['accion'] ?? $_GET['accion'] ?? '';

switch ($accion) {
    case 'login':
        $user = trim($_POST['usuario'] ?? '');
        $pass = trim($_POST['contrasenia'] ?? '');

        $res = consulta(
            "SELECT id_usuario, usuario, `veterinario?` FROM usuario WHERE usuario = ? AND contrasenia = ? AND activo = 1",
            "ss",
            $user, $pass
        );

        if ($fila = $res->fetch_assoc()) {
            $_SESSION['id_usuario'] = $fila['id_usuario'];
            $_SESSION['usuario'] = $fila['usuario'];
            $_SESSION['veterinario'] = $fila['veterinario?'];
            header("Location: ../index.php?page=productos");
            exit();
        } else {
            header("Location: ../index.php?page=login&error=1");
            exit();
        }
        break;

    case 'logout':
        session_destroy();
        header("Location: ../index.php?page=login");
        exit();
        break;

    // AÑADIR PRODUCTO AL CARRITO
    case 'agregar':
        if (isset($_POST['id_producto'])) {
            $id = (int) $_POST['id_producto'];
            $cantidad = max(1, (int) ($_POST['cantidad'] ?? 1));
            $clave = 'prod_' . $id;

            $res = consulta(
                "SELECT id_producto, producto, precio, stock FROM productos WHERE id_producto = ? AND activo = 1",
                "i",
                $id
            );

            if ($prod = $res->fetch_assoc()) {
                if (isset($_SESSION['carrito'][$clave])) {
                    $_SESSION['carrito'][$clave]['cantidad'] = min($_SESSION['carrito'][$clave]['cantidad'] + $cantidad, $prod['stock']);
                } else {
                    $_SESSION['carrito'][$clave] = [
                        'tipo'     => 'producto',
                        'id'       => $id,
                        'producto' => $prod['producto'],
                        'precio'   => (float) $prod['precio'],
                        'stock'    => (int) $prod['stock'],
                        'cantidad' => min($cantidad, (int) $prod['stock'])
                    ];
                }
            }
        }
        header("Location: ../index.php?page=facturas");
        exit();
        break;

    // AÑADIR SERVICIO AL CARRITO
    case 'agregar_servicio':
        if (isset($_POST['id_servicio'])) {
            $id = (int) $_POST['id_servicio'];
            $clave = 'serv_' . $id;

            $res = consulta(
                "SELECT id_servicio, servicio, precio FROM servicios WHERE id_servicio = ? AND activo = 1",
                "i",
                $id
            );

            if ($serv = $res->fetch_assoc()) {
                if (isset($_SESSION['carrito'][$clave])) {
                    $_SESSION['carrito'][$clave]['cantidad'] += 1;
                } else {
                    $_SESSION['carrito'][$clave] = [
                        'tipo'     => 'servicio',
                        'id'       => $id,
                        'producto' => $serv['servicio'],
                        'precio'   => (float) $serv['precio'],
                        'stock'    => null,
                        'cantidad' => 1
                    ];
                }
            }
        }
        header("Location: ../index.php?page=facturas");
        exit();
        break;
    
    // MODIFICAR CANTIDAD DE UN PRODUCTO O SERVICIO EN EL CARRITO
    case 'modificar':
        if (isset($_POST['clave'], $_POST['cantidad'])) {
            $clave = $_POST['clave'];
            $cant = (int) $_POST['cantidad'];

            if (isset($_SESSION['carrito'][$clave])) {
                if ($cant <= 0) {
                    unset($_SESSION['carrito'][$clave]);
                } else {
                    if ($_SESSION['carrito'][$clave]['tipo'] === 'producto') {
                        $_SESSION['carrito'][$clave]['cantidad'] = min($cant, $_SESSION['carrito'][$clave]['stock']);
                    } else {
                        $_SESSION['carrito'][$clave]['cantidad'] = $cant;
                    }
                }
            }
        }
        header("Location: ../index.php?page=facturas");
        exit();
        break;

    case 'registro':
        $user = trim($_POST['usuario'] ?? '');
        $pass = trim($_POST['contrasenia'] ?? '');
        $es_vet = isset($_POST['veterinario']) ? 1 : 0;

        $res = consulta(
            "INSERT INTO usuario (usuario, contrasenia, `veterinario?`) VALUES (?, ?, ?)",
            "ssi",
            $user, $pass, $es_vet
        );

        if ($res) {
            $_SESSION['id_usuario'] = $conection->insert_id;
            $_SESSION['usuario'] = $user;
            $_SESSION['veterinario'] = $es_vet;
            header("Location: ../index.php?page=productos");
            exit();
        } else {
            header("Location: ../index.php?page=login&error=registro");
            exit();
        }
        break;

    // ELIMINAR DEL CARRITO
    case 'eliminar':
        if (isset($_GET['clave'])) {
            unset($_SESSION['carrito'][$_GET['clave']]);
        }
        header("Location: ../index.php?page=facturas");
        exit();
        break;

    // VACIAR CARRITO
    case 'vaciar':
        $_SESSION['carrito'] = [];
        header("Location: ../index.php?page=facturas");
        exit();
        break;

    // FINALIZAR VENTA Y GUARDAR FACTURA
    case 'finalizar_venta':
        if (!empty($_SESSION['carrito'])) {
            $id_usuario = $_SESSION['id_usuario'] ?? null;
            $id_paciente = !empty($_POST['id_paciente']) ? (int) $_POST['id_paciente'] : null;
            $total = 0;

            foreach ($_SESSION['carrito'] as $item) {
                $total += $item['precio'] * $item['cantidad'];
            }

            consulta(
                "INSERT INTO facturas (id_usuario, id_paciente, total) VALUES (?, ?, ?)",
                "iid",
                $id_usuario, $id_paciente, $total
            );

            $id_factura = $conection->insert_id;

            foreach ($_SESSION['carrito'] as $item) {
                $subtotal = $item['precio'] * $item['cantidad'];

                if ($item['tipo'] === 'producto') {
                    consulta(
                        "INSERT INTO detalle_facturas (id_factura, id_producto, cantidad, precio_unitario, subtotal) VALUES (?, ?, ?, ?, ?)",
                        "iiidd",
                        $id_factura, $item['id'], $item['cantidad'], $item['precio'], $subtotal
                    );

                    consulta(
                        "UPDATE productos SET stock = stock - ? WHERE id_producto = ?",
                        "ii",
                        $item['cantidad'], $item['id']
                    );

                } else {
                    consulta(
                        "INSERT INTO detalle_facturas (id_factura, id_servicio, cantidad, precio_unitario, subtotal) VALUES (?, ?, ?, ?, ?)",
                        "iiidd",
                        $id_factura, $item['id'], $item['cantidad'], $item['precio'], $subtotal
                    );
                }
            }

            $_SESSION['carrito'] = [];
        }
        header("Location: ../index.php?page=facturas");
        exit();
        break;
}
?>
