<?php
require_once __DIR__ . "/../config/config.php";

$acceso = ($_GET["tema"] ?? null) === "acceso";
$proforma = ($_GET["tema"] ?? null) === "proforma";
$pedido = filter_input(INPUT_GET, "pedido", FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
$titulo = $acceso ? "Recuperar acceso" : ($proforma ? "Ayuda con tu proforma" : "Ayuda con tu compra");
$asunto = $pedido ? "Consulta sobre el pedido #" . $pedido : $titulo;
$correo = htmlspecialchars(CORREO_SOPORTE, ENT_QUOTES, "UTF-8");
$volver = $acceso ? "auth/login.php" : ($proforma ? "pages/mis-proformas.php" : "index.php");
if (!$acceso && !$proforma && $pedido) {
    $volver = "pages/mis-pedidos.php?id=" . $pedido;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $titulo ?> | InvenTech Solutions</title>
    <link rel="icon" href="<?= BASE_URL ?>favicon.ico">
    <link rel="stylesheet" href="<?= BASE_URL ?>css/header.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>css/historial-cliente.css">
</head>
<body class="pagina-historial">
    <main class="historial">
        <a class="historial-volver" href="<?= BASE_URL . $volver ?>">← Volver</a>
        <section class="historial-documento">
            <h1><?= $titulo ?></h1>
            <?php if ($acceso): ?>
                <p>Solicita a la tienda un restablecimiento de contraseña. Indica el correo de tu cuenta para que puedan verificarla. Nunca envíes tu contraseña.</p>
            <?php elseif ($pedido): ?>
                <p>Ten a mano el número de pedido <strong>#<?= $pedido ?></strong> para consultar por el pago, la entrega o el reembolso.</p>
            <?php else: ?>
                <p>Si buscas una proforma, indica su número y el correo de tu cuenta para que la tienda pueda localizarla.</p>
            <?php endif; ?>
            <?php if ($correo): ?>
                <a class="historial-boton" href="mailto:<?= $correo ?>?subject=<?= rawurlencode($asunto) ?>"><?= $correo ?></a>
            <?php else: ?>
                <p>El correo de soporte aún no está publicado. Si ya te atendieron por otro medio, continúa la consulta por ese canal.</p>
            <?php endif; ?>
        </section>
    </main>
</body>
</html>
