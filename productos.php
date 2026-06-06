<?php
// productos.php - Herramienta de prueba (eliminar en producción)
require_once 'config.php';
$site = 987;
$cartel = obtenerCartelPorSite($site);
echo "ID productos: {$cartel['idproducto1']}, {$cartel['idproducto2']}, {$cartel['idproducto3']}, {$cartel['idproducto4']}, {$cartel['idproducto5']}<br>";
for ($i=1;$i<=5;$i++) {
    echo "Línea $i: " . obtenerNombreProducto(1, $cartel['idproducto'.$i]) . "<br>";
}
?>