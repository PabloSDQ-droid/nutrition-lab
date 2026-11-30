<?php
require_once 'header.php';

// Perfil del ejemplo. Peso en kg y altura en cm.
$peso = 64;
$altura = 170;
$edad = 21;
$factorActividad = 1.55; // Actividad moderada asumida para el LAB.
$superavit = 300;

// Mifflin-St Jeor para un hombre adulto.
$reposo = (10 * $peso) + (6.25 * $altura) - (5 * $edad) + 5;
$mantenimiento = $reposo * $factorActividad;
$objetivoCalculado = $mantenimiento + $superavit;
$objetivo = round($objetivoCalculado / 100) * 100;

// IDs verificados en FoodData Central, tipo SR Legacy.
$alimentos = [
    173904 => 'Avena seca',
    171265 => 'Leche entera (pesada en gramos)',
    173944 => 'Banano sin cascara',
    168878 => 'Arroz blanco cocido',
    171477 => 'Pechuga de pollo cocida, asada, sin piel',
    170379 => 'Brocoli crudo',
    171413 => 'Aceite de oliva',
    170903 => 'Yogur griego natural bajo en grasa',
    170567 => 'Almendras',
    172688 => 'Pan integral',
    173424 => 'Huevo cocido sin cascara',
];

// Comida, FDC ID y gramos de la porcion base.
$plan = [
    ['Desayuno', 173904, 100],
    ['Desayuno', 171265, 300],
    ['Desayuno', 173944, 150],
    ['Almuerzo', 168878, 300],
    ['Almuerzo', 171477, 120],
    ['Almuerzo', 170379, 150],
    ['Almuerzo', 171413, 15],
    ['Merienda', 170903, 200],
    ['Merienda', 170567, 30],
    ['Merienda', 172688, 100],
    ['Cena', 168878, 300],
    ['Cena', 173424, 100],
    ['Cena', 170379, 150],
    ['Cena', 171413, 15],
];

function menuEsc($valor)
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

function menuNumero($valor, $decimales = 1)
{
    return number_format($valor, $decimales, ',', '.');
}

$httpStatus = null;
$error = null;
$filas = [];
$datos = [];
$totales = ['kcal' => 0, 'proteina' => 0, 'carbohidratos' => 0, 'grasa' => 0];

try {
    // Una sola solicitud obtiene los 11 alimentos del menu.
    $parametros = [
        'api_key' => apikey(),
        'fdcIds' => implode(',', array_keys($alimentos)),
        'format' => 'abridged',
        'nutrients' => '203,204,205,208',
    ];
    $url = 'https://api.nal.usda.gov/fdc/v1/foods?'
        . http_build_query($parametros);

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 40,
        CURLOPT_HTTPHEADER => ['Accept: application/json'],
    ]);
    $respuesta = curl_exec($ch);
    $httpStatus = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($respuesta === false) {
        throw new RuntimeException('No se pudo contactar a USDA. Revisa la conexion e intenta nuevamente.');
    }
    if ($httpStatus !== 200) {
        throw new RuntimeException('USDA respondio HTTP ' . $httpStatus
            . '. Revisa la clave o los limites de uso.');
    }
    $resultado = json_decode($respuesta, true);
    if (json_last_error() !== JSON_ERROR_NONE || !is_array($resultado)) {
        throw new RuntimeException('USDA no devolvio una respuesta JSON valida.');
    }

    // En formato abridged, number identifica al nutriente y amount su valor.
    $mapa = ['208' => 'kcal', '203' => 'proteina', '204' => 'grasa', '205' => 'carbohidratos'];
    foreach ($resultado as $alimento) {
        $id = $alimento['fdcId'] ?? null;
        if (!isset($alimentos[$id])) {
            continue;
        }
        $nutrientes = [];
        foreach ($alimento['foodNutrients'] ?? [] as $nutriente) {
            $numero = (string) ($nutriente['number'] ?? '');
            if (!isset($mapa[$numero]) || !isset($nutriente['amount'])) {
                continue;
            }
            $unidadEsperada = $numero === '208' ? 'KCAL' : 'G';
            if (strtoupper($nutriente['unitName'] ?? '') !== $unidadEsperada
                || !is_numeric($nutriente['amount']) || $nutriente['amount'] < 0) {
                throw new RuntimeException('Unidad o valor inesperado en el alimento FDC ' . $id . '.');
            }
            $nutrientes[$mapa[$numero]] = (float) $nutriente['amount'];
        }
        // Los datos ausentes no se sustituyen por cero.
        if (count($nutrientes) !== 4 || $nutrientes['kcal'] <= 0) {
            throw new RuntimeException('Faltan nutrientes para el alimento FDC ' . $id . '.');
        }
        $datos[$id] = [
            'descripcion' => $alimento['description'] ?? '',
            'nutrientes' => $nutrientes,
        ];
    }
    foreach ($alimentos as $id => $nombre) {
        if (!isset($datos[$id])) {
            throw new RuntimeException('USDA no devolvio el alimento FDC ' . $id . '.');
        }
    }

    $caloriasBase = 0;
    foreach ($plan as [$comida, $id, $gramos]) {
        $caloriasBase += $datos[$id]['nutrientes']['kcal'] * $gramos / 100;
    }
    $escala = $objetivo / $caloriasBase;
    foreach ($plan as [$comida, $id, $gramos]) {
        // Redondeo a gramos enteros; se informa la diferencia final con la meta.
        $porcion = round($gramos * $escala);
        $fila = ['comida' => $comida, 'id' => $id, 'gramos' => $porcion];
        foreach ($totales as $nutriente => $total) {
            $fila[$nutriente] = $datos[$id]['nutrientes'][$nutriente] * $porcion / 100;
            $totales[$nutriente] += $fila[$nutriente];
        }
        $filas[] = $fila;
    }
} catch (RuntimeException $e) {
    $error = $e->getMessage();
}
?>

<h1>Menu personalizado</h1>
<p><strong>Objetivo:</strong> aumentar masa muscular. Ejemplo academico para el LAB.</p>
<p>
    Hombre, <?= $edad ?> anos, <?= $peso ?> kg, <?= $altura ?> cm.
    Actividad moderada asumida: factor <?= $factorActividad ?>.
</p>

<table class="table table-bordered">
    <tr><th>Gasto en reposo estimado</th><td><?= menuNumero($reposo) ?> kcal/dia</td></tr>
    <tr><th>Mantenimiento estimado</th><td><?= menuNumero($mantenimiento) ?> kcal/dia</td></tr>
    <tr><th>Superavit del ejemplo</th><td><?= $superavit ?> kcal/dia</td></tr>
    <tr><th>Objetivo antes de redondear</th><td><?= menuNumero($objetivoCalculado) ?> kcal/dia</td></tr>
    <tr class="success"><th>Objetivo diario redondeado</th><td><strong><?= menuNumero($objetivo, 0) ?> kcal</strong></td></tr>
</table>

<?php if ($error !== null): ?>
    <div class="alert alert-danger"><?= menuEsc($error) ?></div>
<?php else: ?>
    <div class="alert alert-success">
        <strong>Consulta USDA exitosa: HTTP <?= $httpStatus ?>.</strong>
        <?= count($datos) ?> alimentos recibidos mediante GET /fdc/v1/foods.
    </div>
    <p>
        La aplicacion selecciona un menu de ejemplo y ajusta sus porciones al objetivo calorico.
        USDA aporta los nutrientes por 100 g; los calculos se hacen en PHP.
        Las porciones corresponden al estado indicado: seco, crudo o cocido.
    </p>
    <div class="table-responsive">
        <table class="table table-bordered table-striped">
            <thead>
            <tr>
                <th>Comida</th><th>Alimento</th><th>FDC ID</th><th>Gramos</th>
                <th>kcal</th><th>Proteina (g)</th><th>Carbohidratos (g)</th><th>Grasa (g)</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($filas as $fila): ?>
                <tr>
                    <td><?= menuEsc($fila['comida']) ?></td>
                    <td><?= menuEsc($alimentos[$fila['id']]) ?></td>
                    <td><?= $fila['id'] ?></td>
                    <td><?= menuNumero($fila['gramos'], 0) ?></td>
                    <td><?= menuNumero($fila['kcal']) ?></td>
                    <td><?= menuNumero($fila['proteina']) ?></td>
                    <td><?= menuNumero($fila['carbohidratos']) ?></td>
                    <td><?= menuNumero($fila['grasa']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
            <tfoot>
            <tr class="success">
                <th colspan="4">TOTAL DIARIO</th>
                <th><?= menuNumero($totales['kcal']) ?></th>
                <th><?= menuNumero($totales['proteina']) ?></th>
                <th><?= menuNumero($totales['carbohidratos']) ?></th>
                <th><?= menuNumero($totales['grasa']) ?></th>
            </tr>
            </tfoot>
        </table>
    </div>
    <p>
        <strong>Diferencia respecto al objetivo:</strong>
        <?= menuNumero($totales['kcal'] - $objetivo) ?> kcal.
        El redondeo de las porciones puede dejar una diferencia pequena.
        Los totales se calculan antes de redondear los valores mostrados.
    </p>
    <p>Las porciones se ajustan por calorias; no se optimizan objetivos de otros nutrientes.</p>
    <details>
        <summary>Descripciones originales devueltas por USDA</summary>
        <ul>
            <?php foreach ($datos as $id => $dato): ?>
                <li>FDC <?= $id ?>: <?= menuEsc($dato['descripcion']) ?></li>
            <?php endforeach; ?>
        </ul>
    </details>
<?php endif; ?>

<p>
    Fuentes:
    <a href="https://fdc.nal.usda.gov/api-guide/">USDA FoodData Central</a>,
    <a href="https://pubmed.ncbi.nlm.nih.gov/2305711/">Mifflin-St Jeor</a> y
    <a href="https://www.hprc-online.org/physical-fitness/training-performance/trying-gain-muscle-use-these-fueling-strategies-bulk">HPRC</a>.
</p>
<p><a href="index.php" class="btn btn-default">Consultar un alimento</a></p>
</div>
<?php require_once 'footer.php'; ?>