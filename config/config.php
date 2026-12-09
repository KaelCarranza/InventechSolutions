<?php

// Ruta pública en XAMPP
define("BASE_URL", "/InventechSolutions/");

// Ruta física del proyecto
define("BASE_PATH", dirname(__DIR__));

const HORAS_RESERVA_PEDIDO = 48;
define("CORREO_SOPORTE", filter_var(getenv("INVENTECH_CORREO_SOPORTE"), FILTER_VALIDATE_EMAIL) ?: "");

?>
