<?php
// Página de prueba: conecta con MySQL y guarda/lista visitas (sirve para demostrar persistencia)
$db = new mysqli(getenv('DB_HOST'), getenv('DB_USER'), getenv('DB_PASS'), getenv('DB_NAME'));
if ($db->connect_error) { http_response_code(500); die('Error de conexión con la BD'); }
$db->query("CREATE TABLE IF NOT EXISTS visitas (id INT AUTO_INCREMENT PRIMARY KEY, fecha TIMESTAMP DEFAULT CURRENT_TIMESTAMP)");
if (isset($_GET['add'])) { $db->query("INSERT INTO visitas () VALUES ()"); header('Location: /'); exit; }
$total = $db->query("SELECT COUNT(*) c FROM visitas")->fetch_assoc()['c'];
echo "<h1>Reto 2 - DAW</h1><p>Conexión PHP-MySQL OK</p><p>Registros en BD: <b>$total</b></p><a href='?add=1'>Insertar registro</a>";
