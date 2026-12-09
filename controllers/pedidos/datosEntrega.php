<?php

function validarDatosEntrega(array $datos): array {
    $leer = static fn(string $campo): string => is_string($datos[$campo] ?? null) ? trim($datos[$campo]) : "";
    $nombre = $leer("nombreContacto");
    $telefono = $leer("telefonoContacto");
    $entrega = $leer("tipoEntrega");
    $direccion = $entrega === "Envio" ? $leer("direccionEntrega") : "";

    if ($nombre === "" || !mb_check_encoding($nombre, "UTF-8") || mb_strlen($nombre) > 120) {
        throw new InvalidArgumentException("Indique un nombre de contacto de hasta 120 caracteres.");
    }
    if (!preg_match('/\A\+?[0-9 ().-]{7,24}\z/', $telefono) || strlen(preg_replace('/\D/', '', $telefono)) < 7) {
        throw new InvalidArgumentException("Indique un teléfono de contacto válido.");
    }
    if (!in_array($entrega, ["Retiro", "Envio"], true)) {
        throw new InvalidArgumentException("Seleccione retiro o envío.");
    }
    if ($entrega === "Envio" && ($direccion === "" || !mb_check_encoding($direccion, "UTF-8") || mb_strlen($direccion) > 500)) {
        throw new InvalidArgumentException("Indique una dirección de envío de hasta 500 caracteres.");
    }

    return [$nombre, $telefono, $entrega, $direccion !== "" ? $direccion : null];
}
