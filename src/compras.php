<?php
require_once "includes/app.php";
require_permiso('compras');

const UNIDADES = ['kg', 'g', 'unidad', 'litro', 'paquete', 'caja', 'saco', 'bolsa', 'docena', 'atado', 'balón', 'galón'];

$ver = in_array($_GET['ver'] ?? '', ['compras', 'insumos'], true) ? $_GET['ver'] : 'compras';
$fechaValida = fn($f) => is_string($f) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $f) ? $f : null;
$alert = '';

/** Busca un insumo por nombre (sin importar mayúsculas) o lo crea. */
function insumo_por_nombre(string $nombre): int
{
    $id = db_val('SELECT id FROM insumos WHERE nombre = ?', [$nombre]);
    if ($id) {
        return (int)$id;
    }
    db_exec('INSERT INTO insumos (nombre) VALUES (?)', [$nombre]);
    return db_insert_id();
}

if (es_post()) {
    csrf_check();
    $accion = $_POST['accion'] ?? '';

    if ($accion === 'compra') {
        $fecha = $fechaValida($_POST['fecha'] ?? null) ?? date('Y-m-d');
        $proveedor = texto($_POST['proveedor'] ?? '', 100);
        $metodo = array_key_exists($_POST['metodo_pago'] ?? '', METODOS_PAGO) ? $_POST['metodo_pago'] : 'efectivo';
        $nota = texto($_POST['nota'] ?? '', 200);
        $lineas = [];
        foreach ((array)($_POST['insumo'] ?? []) as $i => $nombre) {
            $nombre = texto((string)$nombre, 100);
            $cRaw = str_replace(',', '.', trim((string)($_POST['cantidad'][$i] ?? '')));
            $cant = is_numeric($cRaw) && (float)$cRaw > 0 ? round((float)$cRaw, 3) : null;
            $monto = decimal_positivo($_POST['monto'][$i] ?? '');
            if ($nombre === '' && !$cant && !$monto) {
                continue; // fila vacía
            }
            if ($nombre === '' || !$cant || !$monto) {
                $alert = alerta('danger', 'Cada fila necesita insumo, cantidad y cuánto pagaste (mayores a 0).');
                break;
            }
            $lineas[] = [$nombre, round($cant, 3), round($monto, 2)];
        }
        if (!$alert && !$lineas) {
            $alert = alerta('danger', 'Agrega al menos un insumo comprado.');
        }
        if ($fecha > date('Y-m-d')) {
            $alert = alerta('danger', 'La fecha no puede ser futura.');
        }
        if (!$alert) {
            $caja = !empty($_POST['de_caja']) ? caja_abierta() : null;
            $total = round(array_sum(array_column($lineas, 2)), 2);
            $conexion->begin_transaction();
            try {
                db_exec(
                    'INSERT INTO compras (fecha, proveedor, total, metodo_pago, nota, id_usuario) VALUES (?, ?, ?, ?, ?, ?)',
                    [$fecha, $proveedor, $total, $metodo, $nota, usuario_id()]
                );
                $idCompra = db_insert_id();
                $nuevos = [];
                foreach ($lineas as [$nombre, $cant, $monto]) {
                    $existia = db_val('SELECT id FROM insumos WHERE nombre = ?', [$nombre]);
                    $idInsumo = insumo_por_nombre($nombre);
                    if (!$existia) {
                        $nuevos[] = $nombre;
                    }
                    db_exec('UPDATE insumos SET activo = 1 WHERE id = ?', [$idInsumo]);
                    db_exec('INSERT INTO compras_detalle (id_compra, id_insumo, cantidad, subtotal) VALUES (?, ?, ?, ?)', [$idCompra, $idInsumo, $cant, $monto]);
                    // Si es algo que se vende tal cual (gaseosa), suma al stock del producto
                    $ins = db_one('SELECT id_producto, factor FROM insumos WHERE id = ?', [$idInsumo]);
                    if ($ins['id_producto']) {
                        db_exec('UPDATE producto SET existencia = existencia + ? WHERE codproducto = ?', [(int)round($cant * (int)$ins['factor']), (int)$ins['id_producto']]);
                    }
                }
                if ($caja) {
                    $concepto = mb_substr('Compra #' . $idCompra . ($proveedor !== '' ? ' - ' . $proveedor : '') . ': ' . implode(', ', array_column($lineas, 0)), 0, 150);
                    db_exec(
                        "INSERT INTO caja_movimientos (id_caja, tipo, concepto, monto, metodo_pago, id_usuario) VALUES (?, 'egreso', ?, ?, ?, ?)",
                        [(int)$caja['id'], $concepto, $total, $metodo, usuario_id()]
                    );
                    db_exec('UPDATE compras SET id_caja = ?, id_movimiento = ? WHERE id = ?', [(int)$caja['id'], db_insert_id(), $idCompra]);
                }
                $conexion->commit();
            } catch (Throwable $ex) {
                $conexion->rollback();
                throw $ex;
            }
            auditar('compra_registrada', '#' . $idCompra . ' S/ ' . dinero($total) . ($caja ? ' (de caja)' : ''));
            flash('success', 'Compra #' . $idCompra . ' registrada: S/ ' . dinero($total)
                . ($caja ? ' · descontada de la caja' : (!empty($_POST['de_caja']) ? ' · no había caja abierta, no se descontó' : ''))
                . ($nuevos ? ' · Insumos nuevos: ' . implode(', ', $nuevos) . ' (revisa su unidad en “Insumos y precios”)' : ''));
            redirigir('compras.php');
        }
    } elseif ($accion === 'anular') {
        $id = entero($_POST['id'] ?? 0);
        $c = db_one('SELECT * FROM compras WHERE id = ? AND anulada = 0', [$id]);
        if ($c) {
            $conexion->begin_transaction();
            db_exec('UPDATE compras SET anulada = 1 WHERE id = ?', [$id]);
            foreach (db_all('SELECT d.cantidad, i.id_producto, i.factor FROM compras_detalle d INNER JOIN insumos i ON i.id = d.id_insumo WHERE d.id_compra = ? AND i.id_producto IS NOT NULL', [$id]) as $d) {
                db_exec('UPDATE producto SET existencia = GREATEST(0, existencia - ?) WHERE codproducto = ?', [(int)round($d['cantidad'] * (int)$d['factor']), (int)$d['id_producto']]);
            }
            $msg = 'Compra #' . $id . ' anulada';
            if ($c['id_movimiento']) {
                $abierta = db_val("SELECT 1 FROM cajas WHERE id = ? AND estado = 'abierta'", [(int)$c['id_caja']]);
                if ($abierta) {
                    db_exec('DELETE FROM caja_movimientos WHERE id = ?', [(int)$c['id_movimiento']]);
                    $msg .= ' y devuelta a la caja';
                } else {
                    $msg .= '. Esa caja ya se cerró: si te devolvieron el dinero, regístralo como ingreso en Caja';
                }
            }
            $conexion->commit();
            auditar('compra_anulada', '#' . $id . ' S/ ' . dinero($c['total']));
            flash('success', $msg);
        }
        redirigir('compras.php?' . http_build_query(array_intersect_key($_GET, ['desde' => 1, 'hasta' => 1])));
    } elseif ($accion === 'insumo') {
        $id = entero($_POST['id'] ?? 0);
        $nombre = texto($_POST['nombre'] ?? '', 100);
        $unidad = in_array($_POST['unidad'] ?? '', UNIDADES, true) ? $_POST['unidad'] : 'unidad';
        $categoria = texto($_POST['categoria'] ?? '', 50);
        $idProducto = entero($_POST['id_producto'] ?? 0) ?: null;
        $factor = max(1, entero($_POST['factor'] ?? 1));
        $activo = isset($_POST['activo']) ? 1 : 0;
        $repetido = db_val('SELECT id FROM insumos WHERE nombre = ? AND id <> ?', [$nombre, $id]);
        if ($nombre === '') {
            flash('danger', 'Escribe el nombre del insumo');
        } elseif ($repetido) {
            flash('danger', 'Ya existe un insumo con ese nombre');
        } else {
            if ($idProducto && !db_val('SELECT 1 FROM producto WHERE codproducto = ?', [$idProducto])) {
                $idProducto = null;
            }
            if ($id) {
                db_exec('UPDATE insumos SET nombre = ?, unidad = ?, categoria = ?, id_producto = ?, factor = ?, activo = ? WHERE id = ?', [$nombre, $unidad, $categoria, $idProducto, $factor, $activo, $id]);
            } else {
                db_exec('INSERT INTO insumos (nombre, unidad, categoria, id_producto, factor, activo) VALUES (?, ?, ?, ?, ?, 1)', [$nombre, $unidad, $categoria, $idProducto, $factor]);
            }
            flash('success', 'Insumo guardado');
        }
        redirigir('compras.php?ver=insumos');
    } elseif ($accion === 'lote') {
        // Pegar una lista: una línea por insumo -> "Nombre ; unidad ; categoría"
        $creados = 0;
        foreach (preg_split('/\R/', (string)($_POST['lista'] ?? '')) as $linea) {
            $partes = array_map('trim', explode(';', str_replace(["\t", '|'], ';', $linea)));
            $nombre = texto($partes[0] ?? '', 100);
            if ($nombre === '' || db_val('SELECT 1 FROM insumos WHERE nombre = ?', [$nombre])) {
                continue;
            }
            $unidad = mb_strtolower($partes[1] ?? '');
            $unidad = in_array($unidad, UNIDADES, true) ? $unidad : 'unidad';
            db_exec('INSERT INTO insumos (nombre, unidad, categoria) VALUES (?, ?, ?)', [$nombre, $unidad, texto($partes[2] ?? '', 50)]);
            $creados++;
        }
        flash('success', $creados . ' insumos agregados');
        redirigir('compras.php?ver=insumos');
    }
}

$insumos = db_all(
    "SELECT i.*, p.descripcion AS producto,
        (SELECT d.subtotal / d.cantidad FROM compras_detalle d INNER JOIN compras c ON c.id = d.id_compra
          WHERE d.id_insumo = i.id AND c.anulada = 0 ORDER BY c.fecha DESC, c.id DESC LIMIT 1) AS ultimo,
        (SELECT MAX(c.fecha) FROM compras_detalle d INNER JOIN compras c ON c.id = d.id_compra WHERE d.id_insumo = i.id AND c.anulada = 0) AS ultima_fecha,
        (SELECT SUM(d.subtotal) / SUM(d.cantidad) FROM compras_detalle d INNER JOIN compras c ON c.id = d.id_compra
          WHERE d.id_insumo = i.id AND c.anulada = 0 AND c.fecha >= CURDATE() - INTERVAL 30 DAY) AS promedio,
        (SELECT MIN(d.subtotal / d.cantidad) FROM compras_detalle d INNER JOIN compras c ON c.id = d.id_compra
          WHERE d.id_insumo = i.id AND c.anulada = 0 AND c.fecha >= CURDATE() - INTERVAL 90 DAY) AS minimo,
        (SELECT MAX(d.subtotal / d.cantidad) FROM compras_detalle d INNER JOIN compras c ON c.id = d.id_compra
          WHERE d.id_insumo = i.id AND c.anulada = 0 AND c.fecha >= CURDATE() - INTERVAL 90 DAY) AS maximo
     FROM insumos i LEFT JOIN producto p ON p.codproducto = i.id_producto
     ORDER BY i.activo DESC, i.categoria, i.nombre"
);
$caja = caja_abierta();
include_once "includes/header.php";
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3">
    <h1 class="h3 mb-2"><i class="fas fa-shopping-basket"></i> Compras de insumos</h1>
    <div class="btn-group mb-2">
        <a href="compras.php" class="btn btn-<?php echo $ver === 'compras' ? 'dark' : 'outline-dark'; ?>"><i class="fas fa-receipt"></i> Compras</a>
        <a href="compras.php?ver=insumos" class="btn btn-<?php echo $ver === 'insumos' ? 'dark' : 'outline-dark'; ?>"><i class="fas fa-tags"></i> Insumos y precios</a>
    </div>
</div>
<?php echo flash(); ?>
<?php echo $alert; ?>

<?php if ($ver === 'compras') {
    $desde = $fechaValida($_GET['desde'] ?? null) ?? date('Y-m-01');
    $hasta = $fechaValida($_GET['hasta'] ?? null) ?? date('Y-m-d');
    if ($desde > $hasta) {
        [$desde, $hasta] = [$hasta, $desde];
    }
    $compras = db_all(
        "SELECT c.*, u.nombre AS usuario,
            (SELECT GROUP_CONCAT(CONCAT(TRIM(TRAILING '.' FROM TRIM(TRAILING '0' FROM d.cantidad)), ' ', i.unidad, ' ', i.nombre, ' S/ ', d.subtotal) ORDER BY d.id SEPARATOR ' · ')
             FROM compras_detalle d INNER JOIN insumos i ON i.id = d.id_insumo WHERE d.id_compra = c.id) AS detalle
         FROM compras c LEFT JOIN usuario u ON u.idusuario = c.id_usuario
         WHERE c.fecha BETWEEN ? AND ? ORDER BY c.fecha DESC, c.id DESC",
        [$desde, $hasta]
    );
    $totalPeriodo = array_sum(array_map(fn($c) => $c['anulada'] ? 0 : (float)$c['total'], $compras));
    $proveedores = array_column(db_all("SELECT DISTINCT proveedor FROM compras WHERE proveedor <> '' ORDER BY proveedor LIMIT 100"), 'proveedor');
    ?>
    <div class="row">
        <div class="col-lg-6 mb-3">
            <div class="card">
                <div class="card-header bg-primary text-white"><i class="fas fa-plus"></i> Registrar compra</div>
                <div class="card-body">
                    <form method="post" id="formCompra" autocomplete="off">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="accion" value="compra">
                        <div class="form-row">
                            <div class="form-group col-5">
                                <label for="fecha">Fecha</label>
                                <input type="date" id="fecha" name="fecha" class="form-control" value="<?php echo date('Y-m-d'); ?>" max="<?php echo date('Y-m-d'); ?>" required>
                            </div>
                            <div class="form-group col-7">
                                <label for="proveedor">Dónde / proveedor <small class="text-muted">(opcional)</small></label>
                                <input type="text" id="proveedor" name="proveedor" class="form-control" maxlength="100" list="listaProveedores" placeholder="Mercado, distribuidora...">
                                <datalist id="listaProveedores"><?php foreach ($proveedores as $pv) { ?><option value="<?php echo e($pv); ?>"><?php } ?></datalist>
                            </div>
                        </div>
                        <table class="table table-sm mb-1" id="tablaLineas">
                            <thead><tr><th>Insumo</th><th style="width:22%">Cantidad</th><th style="width:26%">Pagaste S/</th><th></th></tr></thead>
                            <tbody></tbody>
                        </table>
                        <datalist id="listaInsumos">
                            <?php foreach ($insumos as $i) { if ($i['activo']) { ?><option value="<?php echo e($i['nombre']); ?>"><?php } } ?>
                        </datalist>
                        <button type="button" class="btn btn-outline-primary btn-sm mb-3" id="btnLinea"><i class="fas fa-plus"></i> Otra fila</button>
                        <div class="form-row">
                            <div class="form-group col-6">
                                <label for="metodo_pago">Pagado con</label>
                                <select id="metodo_pago" name="metodo_pago" class="form-control">
                                    <?php foreach (METODOS_PAGO as $k => $v) { ?><option value="<?php echo $k; ?>"><?php echo e($v); ?></option><?php } ?>
                                </select>
                            </div>
                            <div class="form-group col-6 d-flex align-items-end">
                                <div class="custom-control custom-switch mb-2">
                                    <input type="checkbox" class="custom-control-input" id="de_caja" name="de_caja" value="1" <?php echo $caja ? 'checked' : 'disabled'; ?>>
                                    <label class="custom-control-label" for="de_caja">Sale de la caja<?php echo $caja ? '' : ' <small class="text-muted">(no hay caja abierta)</small>'; ?></label>
                                </div>
                            </div>
                        </div>
                        <div class="form-group">
                            <input type="text" name="nota" class="form-control" maxlength="200" placeholder="Nota (opcional)">
                        </div>
                        <div class="d-flex justify-content-between align-items-center">
                            <div class="h4 mb-0">Total: S/ <span id="totalCompra">0.00</span></div>
                            <button class="btn btn-success btn-lg"><i class="fas fa-save"></i> Guardar compra</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        <div class="col-lg-6 mb-3">
            <div class="card">
                <div class="card-header d-flex flex-wrap justify-content-between align-items-center">
                    <span>Compras del <?php echo e(date('d/m', strtotime($desde))); ?> al <?php echo e(date('d/m', strtotime($hasta))); ?>: <b>S/ <?php echo dinero($totalPeriodo); ?></b></span>
                    <form class="form-inline" method="get">
                        <input type="date" name="desde" class="form-control form-control-sm mr-1" value="<?php echo e($desde); ?>" aria-label="Desde">
                        <input type="date" name="hasta" class="form-control form-control-sm mr-1" value="<?php echo e($hasta); ?>" aria-label="Hasta">
                        <button class="btn btn-sm btn-primary" aria-label="Filtrar"><i class="fas fa-filter"></i></button>
                    </form>
                </div>
                <div class="list-group list-group-flush">
                    <?php if (!$compras) { ?><div class="list-group-item text-muted">No hay compras en estas fechas.</div><?php } ?>
                    <?php foreach ($compras as $c) { ?>
                        <div class="list-group-item<?php echo $c['anulada'] ? ' text-muted' : ''; ?>">
                            <div class="d-flex justify-content-between">
                                <div>
                                    <b>#<?php echo (int)$c['id']; ?></b> · <?php echo e(date('d/m/Y', strtotime($c['fecha']))); ?>
                                    <?php echo $c['proveedor'] !== '' ? ' · ' . e($c['proveedor']) : ''; ?>
                                    <?php if ($c['anulada']) { ?><span class="badge badge-secondary">Anulada</span><?php } ?>
                                    <?php if ($c['id_movimiento'] && !$c['anulada']) { ?><span class="badge badge-info">De caja</span><?php } ?>
                                </div>
                                <b<?php echo $c['anulada'] ? ' style="text-decoration:line-through"' : ''; ?>>S/ <?php echo dinero($c['total']); ?></b>
                            </div>
                            <small><?php echo e($c['detalle'] ?? ''); ?></small>
                            <div class="d-flex justify-content-between align-items-center">
                                <small class="text-muted"><?php echo e(METODOS_PAGO[$c['metodo_pago']] ?? $c['metodo_pago']); ?> · <?php echo e($c['usuario'] ?? ''); ?><?php echo $c['nota'] !== '' ? ' · ' . e($c['nota']) : ''; ?></small>
                                <?php if (!$c['anulada']) { ?>
                                    <form method="post" class="confirmar" data-mensaje="¿Anular la compra #<?php echo (int)$c['id']; ?>?">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="accion" value="anular">
                                        <input type="hidden" name="id" value="<?php echo (int)$c['id']; ?>">
                                        <button class="btn btn-sm btn-link text-danger p-0">Anular</button>
                                    </form>
                                <?php } ?>
                            </div>
                        </div>
                    <?php } ?>
                </div>
            </div>
        </div>
    </div>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            // Último precio por unidad de cada insumo, para orientar al registrar
            const PRECIOS = <?php echo json_encode(array_column(array_map(fn($i) => [$i['nombre'], ['u' => $i['unidad'], 'p' => $i['ultimo'] !== null ? round((float)$i['ultimo'], 2) : null]], $insumos), 1, 0), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG); ?>;
            const tbody = document.querySelector('#tablaLineas tbody');
            function fila() {
                const tr = document.createElement('tr');
                tr.innerHTML = '<td><input name="insumo[]" class="form-control" list="listaInsumos" maxlength="100" placeholder="Pollo, papa..."><small class="text-muted ayuda"></small></td>' +
                    '<td><input name="cantidad[]" type="number" step="0.001" min="0" inputmode="decimal" class="form-control"></td>' +
                    '<td><input name="monto[]" type="number" step="0.01" min="0" inputmode="decimal" class="form-control"></td>' +
                    '<td><button type="button" class="btn btn-sm btn-outline-danger quitar" aria-label="Quitar">&times;</button></td>';
                tbody.appendChild(tr);
                return tr;
            }
            function actualizar() {
                let total = 0;
                tbody.querySelectorAll('tr').forEach(function (tr) {
                    const nombre = tr.querySelector('[name="insumo[]"]').value.trim();
                    const cant = parseFloat(tr.querySelector('[name="cantidad[]"]').value) || 0;
                    const monto = parseFloat(tr.querySelector('[name="monto[]"]').value) || 0;
                    total += monto;
                    const info = PRECIOS[nombre];
                    let txt = '';
                    if (info) {
                        txt = 'en ' + info.u + (info.p !== null ? ' · antes S/ ' + info.p.toFixed(2) + '/' + info.u : '');
                        if (cant > 0 && monto > 0) txt += ' · ahora S/ ' + (monto / cant).toFixed(2) + '/' + info.u;
                    } else if (nombre) {
                        txt = 'Insumo nuevo: se creará';
                    }
                    tr.querySelector('.ayuda').textContent = txt;
                });
                document.getElementById('totalCompra').textContent = total.toFixed(2);
            }
            document.getElementById('btnLinea').addEventListener('click', function () { fila().querySelector('input').focus(); });
            tbody.addEventListener('input', actualizar);
            tbody.addEventListener('click', function (ev) {
                if (ev.target.closest('.quitar')) { ev.target.closest('tr').remove(); if (!tbody.children.length) fila(); actualizar(); }
            });
            for (let i = 0; i < 3; i++) fila();
        });
    </script>
<?php } else {
    $historial = entero($_GET['historial'] ?? 0);
    $productos = db_all('SELECT codproducto, descripcion FROM producto WHERE estado = 1 ORDER BY descripcion');
    $editar = entero($_GET['editar'] ?? 0);
    $ed = $editar ? (array_values(array_filter($insumos, fn($i) => (int)$i['id'] === $editar))[0] ?? null) : null;
    $mes = db_all(
        "SELECT d.id_insumo, SUM(d.cantidad) AS cantidad, SUM(d.subtotal) AS total FROM compras_detalle d INNER JOIN compras c ON c.id = d.id_compra
         WHERE c.anulada = 0 AND c.fecha >= ? GROUP BY d.id_insumo",
        [date('Y-m-01')]
    );
    $mes = array_column($mes, null, 'id_insumo');
    ?>
    <div class="row">
        <div class="col-lg-8 mb-3">
            <div class="card">
                <div class="card-header">Precios por unidad <small class="text-muted">(último, promedio de 30 días y rango de 90 días)</small></div>
                <div class="table-responsive">
                    <table class="table table-sm table-hover mb-0">
                        <thead class="thead-light"><tr><th>Insumo</th><th class="text-right">Último</th><th class="text-right">Promedio</th><th class="text-right">Mín – máx</th><th class="text-right">Este mes</th><th></th></tr></thead>
                        <tbody>
                            <?php if (!$insumos) { ?><tr><td colspan="6" class="text-muted">Aún no hay insumos. Agrégalos a la derecha o pega tu lista.</td></tr><?php } ?>
                            <?php $cat = null; foreach ($insumos as $i) {
                                if ($i['activo'] && $i['categoria'] !== $cat) { $cat = $i['categoria']; ?>
                                    <tr class="table-light"><th colspan="6"><?php echo e($cat !== '' ? $cat : 'Sin categoría'); ?></th></tr>
                                <?php } elseif (!$i['activo'] && $cat !== '__inactivos') { $cat = '__inactivos'; ?>
                                    <tr class="table-light"><th colspan="6" class="text-muted">Ya no se compran</th></tr>
                                <?php }
                                $m = $mes[$i['id']] ?? null; ?>
                                <tr class="<?php echo $i['activo'] ? '' : 'text-muted'; ?>">
                                    <td><a href="?ver=insumos&amp;historial=<?php echo (int)$i['id']; ?>#historial"><?php echo e($i['nombre']); ?></a>
                                        <small class="text-muted">/<?php echo e($i['unidad']); ?></small>
                                        <?php if ($i['producto']) { ?><br><small class="text-info"><i class="fas fa-link"></i> suma stock a <?php echo e($i['producto']); ?> (×<?php echo (int)$i['factor']; ?>)</small><?php } ?>
                                    </td>
                                    <td class="text-right"><?php echo $i['ultimo'] !== null ? dinero($i['ultimo']) . '<br><small class="text-muted">' . e(date('d/m', strtotime($i['ultima_fecha']))) . '</small>' : '—'; ?></td>
                                    <td class="text-right"><?php echo $i['promedio'] !== null ? dinero($i['promedio']) : '—'; ?></td>
                                    <td class="text-right"><?php echo $i['minimo'] !== null ? dinero($i['minimo']) . ' – ' . dinero($i['maximo']) : '—'; ?></td>
                                    <td class="text-right"><?php echo $m ? 'S/ ' . dinero($m['total']) . '<br><small class="text-muted">' . e(rtrim(rtrim($m['cantidad'], '0'), '.')) . ' ' . e($i['unidad']) . '</small>' : '—'; ?></td>
                                    <td><a href="?ver=insumos&amp;editar=<?php echo (int)$i['id']; ?>" class="btn btn-sm btn-outline-primary" aria-label="Editar"><i class="fas fa-edit"></i></a></td>
                                </tr>
                            <?php } ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?php if ($historial) {
                $hi = db_one('SELECT * FROM insumos WHERE id = ?', [$historial]);
                $filas = db_all(
                    'SELECT c.id, c.fecha, c.proveedor, d.cantidad, d.subtotal, d.subtotal / d.cantidad AS unitario FROM compras_detalle d
                     INNER JOIN compras c ON c.id = d.id_compra WHERE d.id_insumo = ? AND c.anulada = 0 ORDER BY c.fecha DESC, c.id DESC LIMIT 30',
                    [$historial]
                );
                if ($hi) { ?>
                <div class="card mt-3" id="historial">
                    <div class="card-header">Historial de precios: <b><?php echo e($hi['nombre']); ?></b> (por <?php echo e($hi['unidad']); ?>)</div>
                    <div class="card-body">
                        <?php if ($filas) { ?><canvas id="gPrecio" height="90"></canvas><?php } ?>
                        <table class="table table-sm mb-0 mt-2">
                            <thead><tr><th>Fecha</th><th>Dónde</th><th class="text-right">Cantidad</th><th class="text-right">Pagado</th><th class="text-right">Precio/<?php echo e($hi['unidad']); ?></th></tr></thead>
                            <tbody>
                                <?php if (!$filas) { ?><tr><td colspan="5" class="text-muted">Sin compras registradas.</td></tr><?php } ?>
                                <?php foreach ($filas as $f) { ?>
                                    <tr><td><?php echo e(date('d/m/Y', strtotime($f['fecha']))); ?></td><td><?php echo e($f['proveedor']); ?></td>
                                        <td class="text-right"><?php echo e(rtrim(rtrim($f['cantidad'], '0'), '.')); ?></td>
                                        <td class="text-right"><?php echo dinero($f['subtotal']); ?></td>
                                        <td class="text-right"><b><?php echo dinero($f['unitario']); ?></b></td></tr>
                                <?php } ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                <?php if ($filas) { $g = array_reverse($filas); ?>
                <script>
                    document.addEventListener('DOMContentLoaded', function () {
                        new Chart(document.getElementById('gPrecio'), {
                            type: 'line',
                            data: { labels: <?php echo json_encode(array_map(fn($f) => date('d/m', strtotime($f['fecha'])), $g)); ?>,
                                datasets: [{ label: 'S/ por <?php echo e($hi['unidad']); ?>', data: <?php echo json_encode(array_map(fn($f) => round((float)$f['unitario'], 2), $g)); ?>, borderColor: '#e21e24', fill: false, lineTension: 0 }] },
                            options: { legend: { display: false }, scales: { yAxes: [{ ticks: { beginAtZero: false } }] } }
                        });
                    });
                </script>
                <?php } } } ?>
        </div>
        <div class="col-lg-4 mb-3">
            <div class="card mb-3">
                <div class="card-header bg-primary text-white"><?php echo $ed ? 'Editar insumo' : 'Nuevo insumo'; ?></div>
                <div class="card-body">
                    <form method="post">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="accion" value="insumo">
                        <input type="hidden" name="id" value="<?php echo (int)($ed['id'] ?? 0); ?>">
                        <div class="form-group">
                            <label for="nombre">Nombre</label>
                            <input type="text" id="nombre" name="nombre" class="form-control" maxlength="100" value="<?php echo e($ed['nombre'] ?? ''); ?>" required>
                        </div>
                        <div class="form-row">
                            <div class="form-group col-6">
                                <label for="unidad">Se compra por</label>
                                <select id="unidad" name="unidad" class="form-control">
                                    <?php foreach (UNIDADES as $u) { ?><option <?php echo ($ed['unidad'] ?? 'kg') === $u ? 'selected' : ''; ?>><?php echo e($u); ?></option><?php } ?>
                                </select>
                            </div>
                            <div class="form-group col-6">
                                <label for="categoria">Categoría</label>
                                <input type="text" id="categoria" name="categoria" class="form-control" maxlength="50" list="listaCategorias" value="<?php echo e($ed['categoria'] ?? ''); ?>" placeholder="Carnes, verduras...">
                                <datalist id="listaCategorias"><?php foreach (array_unique(array_filter(array_column($insumos, 'categoria'))) as $ct) { ?><option value="<?php echo e($ct); ?>"><?php } ?></datalist>
                            </div>
                        </div>
                        <div class="form-group">
                            <label for="id_producto">¿Se vende tal cual? <small class="text-muted">(gaseosas, agua)</small></label>
                            <select id="id_producto" name="id_producto" class="form-control">
                                <option value="0">No, se usa para cocinar</option>
                                <?php foreach ($productos as $p) { ?><option value="<?php echo (int)$p['codproducto']; ?>" <?php echo (int)($ed['id_producto'] ?? 0) === (int)$p['codproducto'] ? 'selected' : ''; ?>>Suma stock a: <?php echo e($p['descripcion']); ?></option><?php } ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="factor">Unidades del producto por cada unidad comprada</label>
                            <input type="number" id="factor" name="factor" min="1" class="form-control" value="<?php echo (int)($ed['factor'] ?? 1); ?>">
                            <small class="text-muted">Ej.: compras por paquete de 12 botellas → 12.</small>
                        </div>
                        <?php if ($ed) { ?>
                            <div class="custom-control custom-switch mb-3">
                                <input type="checkbox" class="custom-control-input" id="activo" name="activo" <?php echo $ed['activo'] ? 'checked' : ''; ?>>
                                <label class="custom-control-label" for="activo">Se sigue comprando</label>
                            </div>
                        <?php } ?>
                        <button class="btn btn-primary btn-block"><i class="fas fa-save"></i> Guardar</button>
                        <?php if ($ed) { ?><a href="?ver=insumos" class="btn btn-secondary btn-block">Cancelar</a><?php } ?>
                    </form>
                </div>
            </div>
            <div class="card">
                <div class="card-header">Pegar una lista</div>
                <div class="card-body">
                    <form method="post">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="accion" value="lote">
                        <textarea name="lista" class="form-control mb-2" rows="6" placeholder="Pollo entero; kg; Carnes&#10;Papa amarilla; kg; Verduras&#10;Aceite; litro; Abarrotes&#10;Gas; balón"></textarea>
                        <small class="text-muted d-block mb-2">Una línea por insumo: <b>nombre ; unidad ; categoría</b>. Puedes copiarlo de Excel. Los que ya existen se saltan.</small>
                        <button class="btn btn-outline-primary btn-block"><i class="fas fa-paste"></i> Agregar lista</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
<?php } ?>
<?php include_once "includes/footer.php"; ?>
