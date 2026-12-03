<?php
// Conexión
$DB_HOST='localhost'; $DB_USER='root'; $DB_PASS=''; $DB_NAME='panteras';
mysqli_report(MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT);
header('Content-Type: application/json; charset=utf-8');

$raw = file_get_contents('php://input');
$req = json_decode($raw, true);
if(!$req){ echo json_encode(['error'=>'bad_request']); exit; }

try{
  $db = new mysqli($DB_HOST,$DB_USER,$DB_PASS,$DB_NAME);
  $db->set_charset('utf8');

  $mode = isset($req['mode']) ? $req['mode'] : 'search';

  // ---------- OPCIONES PARA SELECTS ----------
  if($mode==='options'){
    $field = $req['field'] ?? '';
    $items = [];
    switch($field){
      case 'nacionalidad':
      case 'residencia':
        $q = $db->query("SELECT DISTINCT Nombre FROM pais ORDER BY Nombre");
        while($r = $q->fetch_assoc()){ $items[] = $r['Nombre']; }
      break;
      case 'motivo':
        $q = $db->query("SELECT DISTINCT Motivo FROM motivos ORDER BY Motivo");
        while($r = $q->fetch_assoc()){ $items[] = $r['Motivo']; }
      break;
      case 'lengua':
        $q = $db->query("SELECT DISTINCT Nombre FROM lenguaje ORDER BY Nombre");
        while($r = $q->fetch_assoc()){ $items[] = $r['Nombre']; }
      break;
      case 'frecuencia':
        $q = $db->query("SELECT DISTINCT Rango FROM frec_visita ORDER BY Rango");
        while($r = $q->fetch_assoc()){ $items[] = $r['Rango']; }
      break;
      case 'estudios':
        $q = $db->query("SELECT DISTINCT Grado FROM escolaridad ORDER BY Grado");
        while($r = $q->fetch_assoc()){ $items[] = $r['Grado']; }
      break;
    }
    echo json_encode(['items'=>$items], JSON_UNESCAPED_UNICODE); exit;
  }

  // ---------- BÚSQUEDA Y RESUMEN ----------
  if($mode==='search'){
    $f = $req['filtros'] ?? [];

    $where = [];
    $params = [];
    $types  = '';

    if(!empty($f['inicio'])){ $where[] = "DATE(v.fecha_reg) >= ?"; $params[]=$f['inicio']; $types.='s'; }
    if(!empty($f['fin'])){ $where[] = "DATE(v.fecha_reg) <= ?"; $params[]=$f['fin']; $types.='s'; }
    if(!empty($f['nacionalidad'])){
      $nacs = is_array($f['nacionalidad']) ? array_values($f['nacionalidad']) : [$f['nacionalidad']];
      $ph   = implode(',', array_fill(0, count($nacs), '?'));
      $where[] = "p2.Nombre IN ($ph)";
      foreach($nacs as $n){ $params[] = $n; $types .= 's'; }
    }
    if(!empty($f['residencia'])){ $where[] = "p1.Nombre = ?"; $params[]=$f['residencia']; $types.='s'; }
    if(!empty($f['motivo'])){ $where[] = "m.Motivo = ?"; $params[]=$f['motivo']; $types.='s'; }

    // soporta múltiples lenguas seleccionadas
    if(!empty($f['lengua'])){
      $langs = is_array($f['lengua']) ? $f['lengua'] : [$f['lengua']];
      $conds = [];
      foreach($langs as $lang){
        $conds[] = "(l1.Nombre = ? OR l2.Nombre = ?)";
        $params[] = $lang; $params[] = $lang;
        $types .= 'ss';
      }
      $where[] = '(' . implode(' OR ', $conds) . ')';
    }

    if(!empty($f['frecuencia'])){ $where[] = "f.Rango = ?"; $params[]=$f['frecuencia']; $types.='s'; }
    if(!empty($f['estudios'])){ $where[] = "e.Grado = ?"; $params[]=$f['estudios']; $types.='s'; }

    $whereStr = count($where)>0 ? (' WHERE '.implode(' AND ',$where)) : '';

    $joins = " FROM visitas v
      INNER JOIN pais p1 ON v.residencia = p1.ID
      INNER JOIN pais p2 ON v.nacionalidad = p2.ID
      INNER JOIN escolaridad e ON v.escolaridad = e.ID
      INNER JOIN lenguaje l1 ON v.primera_leng = l1.ID
      INNER JOIN lenguaje l2 ON v.segunda_leng = l2.ID
      INNER JOIN frec_visita f ON v.frecuencia_visita = f.ID
      INNER JOIN motivos m ON v.motivo = m.ID
      INNER JOIN transporte t ON v.medio_transporte = t.ID
      INNER JOIN relacion r ON v.tipo_grupo = r.ID";

    $sqlRows = "SELECT v.sexo, v.edad, p1.Nombre AS residencia, p2.Nombre AS nacionalidad,
                       e.Grado AS escolaridad, v.estado_escolar, l1.Nombre AS primera_leng,
                       l2.Nombre AS segunda_leng, f.Rango AS frecuencia_visita, m.Motivo AS motivo,
                       t.Nombre AS medio_transporte, v.tiempo_traslado, r.Nombre AS tipo_grupo,
                       v.tamano_grupo, v.menores_grupo"
                       .$joins.$whereStr." ORDER BY v.ID";

    $rows = [];
    if($stmt = $db->prepare($sqlRows)){
      if($types!==''){ $stmt->bind_param($types, ...$params); }
      $stmt->execute();
      $res = $stmt->get_result();
      while($r = $res->fetch_assoc()){ $rows[] = $r; }
      $stmt->close();
    }

    // Si no hay filtros → valores base
    $hayFiltros = false; foreach($f as $v){ if(!empty($v)){ $hayFiltros=true; break; } }
    if(!$hayFiltros){
      $resumen = ['totales'=>4000,'nacionales'=>160,'extranjeros'=>3840,'lengua_top'=>'Islandes','motivo_top'=>'Aprender'];
    }else{
      // totales
      $sqlCount = "SELECT COUNT(*) AS c".$joins.$whereStr;
      $c = 0;
      if($stmt=$db->prepare($sqlCount)){
        if($types!==''){ $stmt->bind_param($types, ...$params); }
        $stmt->execute(); $r=$stmt->get_result()->fetch_assoc(); $c=intval($r['c']??0); $stmt->close();
      }

      // extranjeros (nacionalidad != México)
      $sqlExt = "SELECT COUNT(*) AS c".$joins.$whereStr.( $whereStr=='' ? ' WHERE ' : ' AND ' )."p2.Nombre <> 'México'";
      $ext = 0;
      if($stmt=$db->prepare($sqlExt)){
        if($types!==''){ $stmt->bind_param($types, ...$params); }
        $stmt->execute(); $r=$stmt->get_result()->fetch_assoc(); $ext=intval($r['c']??0); $stmt->close();
      }
      $nac = $c - $ext;

      $sqlLen = "SELECT l1.Nombre AS primera_leng, COUNT(*) AS cnt".$joins.$whereStr." GROUP BY l1.Nombre ORDER BY cnt DESC LIMIT 1";
      $lenTop = '—';
      if($stmt=$db->prepare($sqlLen)){
        if($types!==''){ $stmt->bind_param($types, ...$params); }
        $stmt->execute(); $r=$stmt->get_result()->fetch_assoc(); $lenTop=$r['primera_leng'] ?? '—'; $stmt->close();
      }

      // motivo top
      $sqlMot = "SELECT m.Motivo AS motivo, COUNT(*) AS cnt".$joins.$whereStr." GROUP BY m.Motivo ORDER BY cnt DESC LIMIT 1";
      $motTop = '—';
      if($stmt=$db->prepare($sqlMot)){
        if($types!==''){ $stmt->bind_param($types, ...$params); }
        $stmt->execute(); $r=$stmt->get_result()->fetch_assoc(); $motTop=$r['motivo'] ?? '—'; $stmt->close();
      }

      $resumen = ['totales'=>$c,'nacionales'=>$nac,'extranjeros'=>$ext,'lengua_top'=>$lenTop,'motivo_top'=>$motTop];
    }

    // Tabla País
    $paisMap = [];
    // Residentes por país de residencia (p1)
    $sqlResXRes = "SELECT p1.Nombre AS pais, COUNT(*) AS residentes".$joins.$whereStr." GROUP BY p1.Nombre";
    if($stmt=$db->prepare($sqlResXRes)){
      if($types!==''){ $stmt->bind_param($types, ...$params); }
      $stmt->execute();
      $res=$stmt->get_result();
      while($r=$res->fetch_assoc()){
        $k = $r['pais']; if($k===null) continue;
        if(!isset($paisMap[$k])){ $paisMap[$k]=['pais'=>$k,'residentes'=>0,'visitantes'=>0,'primer_lengua'=>'—','segunda_lengua'=>'—']; }
        $paisMap[$k]['residentes'] = intval($r['residentes']);
      }
      $stmt->close();
    }

    // Visitantes por país de nacionalidad (p2)
    $sqlVisXNac = "SELECT p2.Nombre AS pais, COUNT(*) AS visitantes".$joins.$whereStr." GROUP BY p2.Nombre";
    if($stmt=$db->prepare($sqlVisXNac)){
      if($types!==''){ $stmt->bind_param($types, ...$params); }
      $stmt->execute();
      $res=$stmt->get_result();
      while($r=$res->fetch_assoc()){
        $k = $r['pais']; if($k===null) continue;
        if(!isset($paisMap[$k])){ $paisMap[$k]=['pais'=>$k,'residentes'=>0,'visitantes'=>0,'primer_lengua'=>'—','segunda_lengua'=>'—']; }
        $paisMap[$k]['visitantes'] = intval($r['visitantes']);
      }
      $stmt->close();
    }

    // Lenguas 
    $langMap = []; 
    $sqlLangByNac = "SELECT p2.Nombre AS pais, l1.Nombre AS lengua, COUNT(*) AS cnt".$joins.$whereStr." GROUP BY p2.Nombre, l1.Nombre";
    if($stmt=$db->prepare($sqlLangByNac)){
      if($types!==''){ $stmt->bind_param($types, ...$params); }
      $stmt->execute();
      $res=$stmt->get_result();
      while($r=$res->fetch_assoc()){
        $k = $r['pais']; if($k===null) continue;
        if(!isset($langMap[$k])){ $langMap[$k]=[]; }
        $langMap[$k][] = ['lengua'=>$r['lengua'], 'cnt'=>intval($r['cnt'])];
      }
      $stmt->close();
    }
    foreach($langMap as $k=>$arr){
      usort($arr, function($a,$b){ return $b['cnt']<=>$a['cnt']; });
      if(!isset($paisMap[$k])){ $paisMap[$k]=['pais'=>$k,'residentes'=>0,'visitantes'=>0,'primer_lengua'=>'—','segunda_lengua'=>'—']; }
      $paisMap[$k]['primer_lengua'] = $arr[0]['lengua'] ?? '—';
      $paisMap[$k]['segunda_lengua'] = $arr[1]['lengua'] ?? '—';
    }

    $pais = array_values($paisMap);
    usort($pais, function($a,$b){
      $ta = ($a['residentes']+$a['visitantes']);
      $tb = ($b['residentes']+$b['visitantes']);
      return $tb <=> $ta;
    });

    echo json_encode(['resumen'=>$resumen,'visitas'=>$rows,'pais'=>$pais], JSON_UNESCAPED_UNICODE); exit;
  }

  echo json_encode(['error'=>'mode_not_supported']);
}catch(Throwable $e){
  http_response_code(500);
  echo json_encode(['error'=>'server_error','detail'=>$e->getMessage()]);
}
?>

