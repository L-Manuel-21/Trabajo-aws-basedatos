<?php
// ================== CONFIG ==================
error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
ini_set('display_errors', 1);
require_once __DIR__ . '/vendor/autoload.php';

use Aws\S3\S3Client;
use Aws\Exception\AwsException;

// --- RDS ---
$host = "basedatos-web.cc9saui86zew.us-east-1.rds.amazonaws.com";
$dbname = "miweb";
$username = "admin";
$password = "luisluffy08";

// --- S3 ---
$bucket = 'servidor-s3-25';
$region = 'us-east-1';

try {
    $s3 = new S3Client([
        'version' => 'latest',
        'region' => $region
    ]);
} catch (Throwable $e) {
    die("Error inicializando S3: " . $e->getMessage());
}

// --- Conectar RDS ---
try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("Error RDS: " . $e->getMessage());
}

// --- Helpers ---
function sanitizeFileName($name) {
    return preg_replace('/[^\w\.\-]+/', '_', $name);
}

$message = '';
$edit = null;

// --- Manejo de eliminar ---
if (isset($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    // Eliminar imagen del S3
    $stmt = $pdo->prepare("SELECT imagen_url FROM personas WHERE id=?");
    $stmt->execute([$id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($row && $row['imagen_url']) {
        $key = parse_url($row['imagen_url'], PHP_URL_PATH);
        $key = ltrim($key, '/');
        try {
            $s3->deleteObject(['Bucket' => $bucket, 'Key' => $key]);
        } catch (AwsException $e) {}
    }
    // Eliminar registro
    $stmt = $pdo->prepare("DELETE FROM personas WHERE id=?");
    $stmt->execute([$id]);
    header("Location: ".$_SERVER['PHP_SELF']);
    exit;
}

// --- Manejo de editar ---
if (isset($_GET['edit'])) {
    $id = (int)$_GET['edit'];
    $stmt = $pdo->prepare("SELECT * FROM personas WHERE id=?");
    $stmt->execute([$id]);
    $edit = $stmt->fetch(PDO::FETCH_ASSOC);
}

// --- Guardar o actualizar registro ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nombre = $_POST['nombre'] ?? '';
    $apellido = $_POST['apellido'] ?? '';
    $edad = $_POST['edad'] ?? '';
    $gmail = $_POST['gmail'] ?? '';
    $telefono = $_POST['telefono'] ?? '';
    $imagen_url = $edit['imagen_url'] ?? '';

    // Subida de imagen si hay archivo nuevo
    if (isset($_FILES['imagen']) && $_FILES['imagen']['error'] === UPLOAD_ERR_OK) {
        $tmp = $_FILES['imagen']['tmp_name'];
        $orig = basename($_FILES['imagen']['name']);
        $key = "uploads/" . uniqid() . "-" . sanitizeFileName($orig);
        try {
            $res = $s3->putObject([
                'Bucket' => $bucket,
                'Key' => $key,
                'SourceFile' => $tmp
            ]);
            $imagen_url = $res['ObjectURL'] ?? "https://{$bucket}.s3.{$region}.amazonaws.com/{$key}";
        } catch (AwsException $e) {
            $message = "Error al subir imagen: " . htmlspecialchars($e->getMessage());
        }
    }

    if (!$message) {
        if ($edit) {
            // Actualizar
            $stmt = $pdo->prepare("UPDATE personas SET nombre=?, apellido=?, edad=?, gmail=?, telefono=?, imagen_url=? WHERE id=?");
            $stmt->execute([$nombre, $apellido, $edad, $gmail, $telefono, $imagen_url, $edit['id']]);
            $message = "Registro actualizado correctamente ✅";
        } else {
            // Nuevo registro
            $stmt = $pdo->prepare("INSERT INTO personas (nombre, apellido, edad, gmail, telefono, imagen_url) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->execute([$nombre, $apellido, $edad, $gmail, $telefono, $imagen_url]);
            $message = "Registro guardado correctamente ✅";
        }

        // Evitar reenvío al recargar
        header("Location: ".$_SERVER['PHP_SELF']);
        exit;
    }
}

// --- Obtener todos los registros ---
$stmt = $pdo->query("SELECT * FROM personas ORDER BY id DESC");
$personas = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Registro Personas</title>
<style>
/* ===== FUENTES Y VARIABLES ===== */
@import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap');

:root {
    --primary-color: #6366f1;
    --primary-hover: #5b5bd6;
    --success-color: #10b981;
    --success-hover: #059669;
    --error-color: #ef4444;
    --error-hover: #dc2626;
    --warning-color: #f59e0b;
    --neutral-50: #f8fafc;
    --neutral-100: #f1f5f9;
    --neutral-200: #e2e8f0;
    --neutral-300: #cbd5e1;
    --neutral-400: #94a3b8;
    --neutral-500: #64748b;
    --neutral-600: #475569;
    --neutral-700: #334155;
    --neutral-800: #1e293b;
    --neutral-900: #0f172a;
    --border-radius: 12px;
    --border-radius-lg: 16px;
    --shadow-sm: 0 1px 2px 0 rgb(0 0 0 / 0.05);
    --shadow: 0 1px 3px 0 rgb(0 0 0 / 0.1), 0 1px 2px -1px rgb(0 0 0 / 0.1);
    --shadow-md: 0 4px 6px -1px rgb(0 0 0 / 0.1), 0 2px 4px -2px rgb(0 0 0 / 0.1);
    --shadow-lg: 0 10px 15px -3px rgb(0 0 0 / 0.1), 0 4px 6px -4px rgb(0 0 0 / 0.1);
    --shadow-xl: 0 20px 25px -5px rgb(0 0 0 / 0.1), 0 8px 10px -6px rgb(0 0 0 / 0.1);
}

/* ===== ESTILOS GENERALES ===== */
* {
    box-sizing: border-box;
}

body {
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', system-ui, sans-serif;
    line-height: 1.6;
    color: var(--neutral-700);
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    min-height: 100vh;
    margin: 0;
    padding: 20px;
}

.container {
    max-width: 1200px;
    margin: 0 auto;
    background: rgba(255, 255, 255, 0.95);
    backdrop-filter: blur(10px);
    border-radius: var(--border-radius-lg);
    padding: 40px;
    box-shadow: var(--shadow-xl);
}

h1 {
    font-size: 2.5rem;
    font-weight: 700;
    color: var(--neutral-800);
    margin-bottom: 10px;
    background: linear-gradient(135deg, var(--primary-color), var(--warning-color));
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    background-clip: text;
    text-align: center;
}

h2 {
    font-size: 1.75rem;
    font-weight: 600;
    color: var(--neutral-700);
    margin: 40px 0 20px 0;
    position: relative;
    padding-bottom: 10px;
}

h2::after {
    content: '';
    position: absolute;
    bottom: 0;
    left: 0;
    width: 50px;
    height: 3px;
    background: linear-gradient(90deg, var(--primary-color), var(--warning-color));
    border-radius: 2px;
}

/* ===== FORMULARIO ===== */
form {
    background: white;
    padding: 30px;
    border-radius: var(--border-radius);
    box-shadow: var(--shadow-lg);
    margin-bottom: 40px;
    border: 1px solid var(--neutral-200);
    position: relative;
    overflow: hidden;
}

form::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    height: 4px;
    background: linear-gradient(90deg, var(--primary-color), var(--warning-color));
}

.form-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 20px;
    margin-bottom: 20px;
}

.form-group-full {
    grid-column: 1 / -1;
}

input {
    width: 100%;
    padding: 14px 16px;
    border: 2px solid var(--neutral-200);
    border-radius: var(--border-radius);
    font-size: 15px;
    font-weight: 400;
    transition: all 0.3s ease;
    background: var(--neutral-50);
    color: var(--neutral-700);
}

input:focus {
    outline: none;
    border-color: var(--primary-color);
    background: white;
    box-shadow: 0 0 0 3px rgb(99 102 241 / 0.1);
    transform: translateY(-1px);
}

input::placeholder {
    color: var(--neutral-400);
    font-weight: 400;
}

input[type="file"] {
    padding: 12px 16px;
    background: white;
    border: 2px dashed var(--neutral-300);
    cursor: pointer;
    transition: all 0.3s ease;
}

input[type="file"]:hover {
    border-color: var(--primary-color);
    background: var(--neutral-50);
}

/* ===== BOTONES ===== */
button {
    background: linear-gradient(135deg, var(--success-color), var(--success-hover));
    color: white;
    border: none;
    padding: 14px 28px;
    border-radius: var(--border-radius);
    font-size: 15px;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.3s ease;
    box-shadow: var(--shadow);
    display: inline-flex;
    align-items: center;
    gap: 8px;
}

button:hover {
    transform: translateY(-2px);
    box-shadow: var(--shadow-lg);
    background: linear-gradient(135deg, var(--success-hover), var(--success-color));
}

button:active {
    transform: translateY(0);
}

a.cancel {
    display: inline-flex;
    align-items: center;
    margin-left: 15px;
    padding: 14px 20px;
    color: var(--error-color);
    text-decoration: none;
    font-weight: 500;
    border-radius: var(--border-radius);
    transition: all 0.3s ease;
    border: 2px solid var(--error-color);
    background: white;
}

a.cancel:hover {
    background: var(--error-color);
    color: white;
    transform: translateY(-1px);
    box-shadow: var(--shadow-md);
}

/* ===== MENSAJES ===== */
.ok {
    background: linear-gradient(135deg, #d1fae5, #a7f3d0);
    color: #065f46;
    padding: 16px 20px;
    border: none;
    border-radius: var(--border-radius);
    margin-bottom: 20px;
    font-weight: 500;
    box-shadow: var(--shadow);
    border-left: 4px solid var(--success-color);
}

.err {
    background: linear-gradient(135deg, #fee2e2, #fecaca);
    color: #991b1b;
    padding: 16px 20px;
    border: none;
    border-radius: var(--border-radius);
    margin-bottom: 20px;
    font-weight: 500;
    box-shadow: var(--shadow);
    border-left: 4px solid var(--error-color);
}

/* ===== TABLA ===== */
.table-container {
    background: white;
    border-radius: var(--border-radius);
    overflow: hidden;
    box-shadow: var(--shadow-lg);
    border: 1px solid var(--neutral-200);
}

table {
    width: 100%;
    border-collapse: collapse;
    font-size: 14px;
}

th {
    background: linear-gradient(135deg, var(--neutral-800), var(--neutral-700));
    color: white;
    font-weight: 600;
    padding: 16px 12px;
    text-align: left;
    font-size: 13px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

td {
    padding: 16px 12px;
    border-bottom: 1px solid var(--neutral-100);
    vertical-align: middle;
}

tr:hover {
    background: linear-gradient(135deg, var(--neutral-50), rgba(99, 102, 241, 0.05));
}

tr:last-child td {
    border-bottom: none;
}

/* ===== IMÁGENES ===== */
img {
    max-width: 60px;
    height: 60px;
    object-fit: cover;
    border-radius: 50%;
    border: 3px solid var(--neutral-200);
    transition: all 0.3s ease;
    box-shadow: var(--shadow-sm);
}

img:hover {
    transform: scale(1.1);
    border-color: var(--primary-color);
    box-shadow: var(--shadow-md);
}

/* ===== BOTONES DE ACCIÓN ===== */
.actions {
    display: flex;
    gap: 8px;
}

a.edit, a.delete {
    padding: 8px 16px;
    border-radius: 8px;
    text-decoration: none;
    color: white;
    font-size: 13px;
    font-weight: 500;
    transition: all 0.3s ease;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    box-shadow: var(--shadow-sm);
}

a.edit {
    background: linear-gradient(135deg, var(--primary-color), var(--primary-hover));
}

a.edit:hover {
    transform: translateY(-1px);
    box-shadow: var(--shadow-md);
    background: linear-gradient(135deg, var(--primary-hover), var(--primary-color));
}

a.delete {
    background: linear-gradient(135deg, var(--error-color), var(--error-hover));
}

a.delete:hover {
    transform: translateY(-1px);
    box-shadow: var(--shadow-md);
    background: linear-gradient(135deg, var(--error-hover), var(--error-color));
}

/* ===== RESPONSIVE ===== */
@media (max-width: 768px) {
    body {
        padding: 10px;
    }
    
    .container {
        padding: 20px;
    }
    
    h1 {
        font-size: 2rem;
    }
    
    .form-grid {
        grid-template-columns: 1fr;
    }
    
    table {
        font-size: 12px;
    }
    
    th, td {
        padding: 12px 8px;
    }
    
    .actions {
        flex-direction: column;
    }
    
    a.edit, a.delete {
        font-size: 12px;
        padding: 6px 12px;
    }
}

/* ===== ANIMACIONES ===== */
@keyframes fadeInUp {
    from {
        opacity: 0;
        transform: translateY(30px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

.container {
    animation: fadeInUp 0.6s ease-out;
}

/* ===== EFECTOS ADICIONALES ===== */
.table-container {
    position: relative;
    overflow: hidden;
}

.table-container::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    height: 2px;
    background: linear-gradient(90deg, var(--primary-color), var(--warning-color));
    z-index: 1;
}
</style>
</head>
<body>
<div class="container">
<h1>Registro de Personas</h1>

<?php if ($message): ?>
<div class="<?php echo (strpos($message,'✅')!==false ? 'ok' : 'err'); ?>">
<?= $message ?>
</div>
<?php endif; ?>

<form method="post" enctype="multipart/form-data">
<div class="form-grid">
<input type="text" name="nombre" placeholder="Nombre" required value="<?=htmlspecialchars($edit['nombre'] ?? '')?>">
<input type="text" name="apellido" placeholder="Apellido" required value="<?=htmlspecialchars($edit['apellido'] ?? '')?>">
<input type="number" name="edad" placeholder="Edad" required value="<?=htmlspecialchars($edit['edad'] ?? '')?>">
<input type="email" name="gmail" placeholder="Gmail" required value="<?=htmlspecialchars($edit['gmail'] ?? '')?>">
<input type="text" name="telefono" placeholder="Teléfono" required value="<?=htmlspecialchars($edit['telefono'] ?? '')?>">
<div class="form-group-full">
<input type="file" name="imagen">
</div>
</div>
<button type="submit"><?= $edit ? 'Actualizar' : 'Guardar' ?></button>
<?php if($edit): ?><a href="<?= $_SERVER['PHP_SELF'] ?>" class="cancel">Cancelar</a><?php endif; ?>
</form>

<h2>Personas registradas</h2>
<div class="table-container">
<table>
<tr>
<th>Nombre</th><th>Apellido</th><th>Edad</th><th>Gmail</th><th>Teléfono</th><th>Imagen</th><th>Acciones</th>
</tr>
<?php foreach($personas as $p): ?>
<tr>
<td><?=htmlspecialchars($p['nombre'])?></td>
<td><?=htmlspecialchars($p['apellido'])?></td>
<td><?=htmlspecialchars($p['edad'])?></td>
<td><?=htmlspecialchars($p['gmail'])?></td>
<td><?=htmlspecialchars($p['telefono'])?></td>
<td><?php if($p['imagen_url']): ?><a href="<?=$p['imagen_url']?>" target="_blank"><img src="<?=$p['imagen_url']?>"></a><?php endif;?></td>
<td>
    <div class="actions">
        <a href="?edit=<?=$p['id']?>" class="edit">Editar</a>
        <a href="?delete=<?=$p['id']?>" class="delete" onclick="return confirm('¿Seguro que deseas eliminar este registro?')">Eliminar</a>
    </div>
</td>
</tr>
<?php endforeach; ?>
</table>
</div>
</div>
</body>
</html>
