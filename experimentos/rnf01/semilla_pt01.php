<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
use ErpPyme\Core\Database;
use ErpPyme\Modules\Catalogo\ServicioProductos;
use ErpPyme\Modules\Movimientos\ServicioMovimientos;

$bd = Database::conexion();
if (getenv('ERP_DB_NAME') !== 'erp_validacion') {
    throw new RuntimeException('Estas pruebas solo se permiten en la base aislada erp_validacion.');
}
$accion = $argv[1] ?? '';
$resultado = ['accion'=>$accion, 'fecha'=>date('c')];
if ($accion === 'preparar') {
    $s=$bd->prepare('INSERT INTO usuario(email,nombre,password_hash,rol) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE activo=1');
    $s->execute(['operador@validacion.local','Operador de pruebas',password_hash(getenv('ERP_ADMIN_PASSWORD'),PASSWORD_BCRYPT,['cost'=>12]),'OPERADOR']);
    $resultado['mysql']=$bd->query('SELECT VERSION()')->fetchColumn();
    $resultado['aislamiento']=$bd->query('SELECT @@transaction_isolation')->fetchColumn();
    $resultado['php']=PHP_VERSION;
    $resultado['curl']=extension_loaded('curl');
    $resultado['opcache_validate_timestamps']=ini_get('opcache.validate_timestamps');
}
if ($accion === 'rollback') {
    $root = new PDO('mysql:host='.getenv('ERP_DB_HOST').';port='.getenv('ERP_DB_PORT').';dbname=erp_validacion;charset=utf8mb4','root',getenv('ERP_TEST_ROOT_PASS'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $bd->exec("INSERT INTO categoria(nombre) VALUES('Prueba de rollback')");
    $cid=(int)$bd->lastInsertId();
    $producto=(new ServicioProductos($bd))->crear(['idCategoria'=>$cid,'sku'=>'QA-ROLLBACK','nombre'=>'Producto rollback','unidadMedida'=>'UN','stockInicial'=>5,'puntoReorden'=>2,'precioCompra'=>100,'precioVenta'=>150],1);
    $id=(int)$producto['id'];
    $antes=$bd->query("SELECT COUNT(*) FROM movimiento_stock WHERE id_producto=$id")->fetchColumn();
    $root->exec("CREATE TRIGGER qa_fallo_actualizar BEFORE UPDATE ON producto FOR EACH ROW BEGIN IF OLD.id_producto=$id THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Fallo inyectado para verificar atomicidad'; END IF; END");
    $fallo=false;
    try {
        (new ServicioMovimientos($bd))->registrar(['idProducto'=>$id,'tipo'=>'ENTRADA','cantidad'=>2,'motivo'=>'Prueba controlada de atomicidad'],1);
    } catch (PDOException $e) {
        $fallo=$e->getCode()==='45000';
    } finally {
        $root->exec('DROP TRIGGER IF EXISTS qa_fallo_actualizar');
    }
    $stock=(float)$bd->query("SELECT stock_actual FROM producto WHERE id_producto=$id")->fetchColumn();
    $despues=$bd->query("SELECT COUNT(*) FROM movimiento_stock WHERE id_producto=$id")->fetchColumn();
    $resultado += ['fallo_inyectado_observado'=>$fallo,'stock_antes'=>5,'stock_despues'=>$stock,'movimientos_antes'=>(int)$antes,'movimientos_despues'=>(int)$despues,'transaccion_abierta'=>$bd->inTransaction()];
    $resultado['correcto']=$fallo && $stock===5.0 && $antes===$despues && !$bd->inTransaction();
}
if ($accion === 'sembrar') {
    if ((int)$bd->query("SELECT COUNT(*) FROM producto WHERE sku LIKE 'PT-%'")->fetchColumn()!==0) {
        throw new RuntimeException('El volumen PT ya fue sembrado; no se duplica.');
    }
    $bd->beginTransaction();
    $bd->exec("INSERT INTO categoria(nombre) VALUES('Carga sintética de rendimiento')");
    $cid=(int)$bd->lastInsertId();
    $p=$bd->prepare('INSERT INTO producto(id_categoria,sku,nombre,unidad_medida,stock_actual,punto_reorden,precio_compra,precio_venta) VALUES(?,?,?,\'UN\',87,90,1000,1500)');
    $m=$bd->prepare('INSERT INTO movimiento_stock(id_producto,id_usuario,tipo,cantidad,stock_anterior,stock_posterior,motivo) VALUES(?,1,?,?,?,?,\'Carga sintética PT01\')');
    for($i=1;$i<=5000;$i++) {
        $p->execute([$cid,sprintf('PT-%05d',$i),sprintf('Producto sintético %05d',$i)]);
        $id=(int)$bd->lastInsertId();
        foreach([['ENTRADA',100,0,100],['SALIDA',10,100,90],['DEVOLUCION',2,90,92],['SALIDA',5,92,87]] as $r) $m->execute([$id,...$r]);
    }
    $bd->commit();
    $resultado['productos_sinteticos']=5000;
    $resultado['movimientos_sinteticos']=20000;
}
if ($accion === 'integridad') {
    $resultado['productos']=(int)$bd->query('SELECT COUNT(*) FROM producto')->fetchColumn();
    $resultado['movimientos']=(int)$bd->query('SELECT COUNT(*) FROM movimiento_stock')->fetchColumn();
    $resultado['stocks_negativos']=(int)$bd->query('SELECT COUNT(*) FROM producto WHERE stock_actual<0')->fetchColumn();
    $resultado['saldos_incoherentes']=(int)$bd->query("SELECT COUNT(*) FROM producto p LEFT JOIN (SELECT id_producto,SUM(CASE WHEN tipo='SALIDA' THEN -cantidad ELSE cantidad END) saldo FROM movimiento_stock GROUP BY id_producto) m ON m.id_producto=p.id_producto WHERE ABS(p.stock_actual-COALESCE(m.saldo,0))>0.0001")->fetchColumn();
    $resultado['movimientos_huerfanos']=(int)$bd->query('SELECT COUNT(*) FROM movimiento_stock m LEFT JOIN producto p ON p.id_producto=m.id_producto WHERE p.id_producto IS NULL')->fetchColumn();
    $resultado['correcto']=$resultado['stocks_negativos']===0 && $resultado['saldos_incoherentes']===0 && $resultado['movimientos_huerfanos']===0;
}
echo json_encode($resultado,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE),PHP_EOL;
exit(($resultado['correcto']??true)?0:1);
