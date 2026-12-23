<?php
// Pruebas funcionales y de seguridad automatizadas de la plataforma, sobre la demostración local.
// Las referencias OWASP usan la numeración del OWASP Top 10:2025 (ver OWASP.md).
// No usar contra producción: crean y modifican datos, y la última prueba bloquea temporalmente el ingreso.
//
//   php tests/funcionales.php URL_DEMO CARPETA_PRIVATE_DEMO [--informe archivo.md]
//   ej.: php tests/funcionales.php http://127.0.0.1:8095/ demo/.run/private --informe tests/resultados.md
//
// Lo normal es ejecutarlas con tests/ejecutar.sh, que reinicia la demo, la levanta y las corre.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
foreach (['curl', 'pdo_sqlite'] as $ext) if (!extension_loaded($ext)) { fwrite(STDERR, "Falta la extensión PHP: $ext\n"); exit(2); }

$base = rtrim($argv[1] ?? '', '/') . '/';
$priv = rtrim((string) realpath($argv[2] ?? ''), '/');
$informe = null;
if (($i = array_search('--informe', $argv, true)) !== false) $informe = $argv[$i + 1] ?? null;
if ($base === '/' || !is_file("$priv/gestion.sqlite") || !is_file("$priv/config.php")) {
    fwrite(STDERR, "Uso: php tests/funcionales.php URL_DEMO CARPETA_PRIVATE_DEMO [--informe archivo.md]\n");
    exit(2);
}
// Salvaguarda: solo contra la demo local.
$host = parse_url($base, PHP_URL_HOST);
if (!in_array($host, ['127.0.0.1', 'localhost', '[::1]', '::1'], true)) { fwrite(STDERR, "Estas pruebas solo se ejecutan contra la demo local (127.0.0.1).\n"); exit(2); }

date_default_timezone_set('America/Santiago');
const CLAVE = 'Demo-Gestion-2026';
$config = require "$priv/config.php";

// ---------- Cliente HTTP con sesión propia ----------
final class Cliente {
    private CurlHandle $h;
    public int $status = 0;
    public array $headers = [];
    public string $body = '';
    public function __construct(private string $base) {
        $this->h = curl_init();
        curl_setopt_array($this->h, [CURLOPT_COOKIEFILE => '', CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 30]);
    }
    private function run(string $url, ?array $post = null, bool $multipart = false): self {
        $this->headers = [];
        curl_setopt($this->h, CURLOPT_URL, $url);
        curl_setopt($this->h, CURLOPT_HEADERFUNCTION, function ($ch, $line) {
            if (str_contains($line, ':')) { [$k, $v] = explode(':', $line, 2); $this->headers[strtolower(trim($k))][] = trim($v); }
            return strlen($line);
        });
        if ($post === null) curl_setopt($this->h, CURLOPT_HTTPGET, true);
        else curl_setopt($this->h, CURLOPT_POSTFIELDS, $multipart ? $post : http_build_query($post));
        $this->body = (string) curl_exec($this->h);
        $this->status = (int) curl_getinfo($this->h, CURLINFO_RESPONSE_CODE);
        return $this;
    }
    public function get(string $query = ''): self { return $this->run($this->base . ($query !== '' ? '?' . ltrim($query, '?') : '')); }
    public function post(array $data, bool $multipart = false): self { return $this->run($this->base, $data, $multipart); }
    /** Cookies de la sesión, para reutilizarlas en peticiones paralelas. */
    public function cookie(): string {
        $p = [];
        foreach (curl_getinfo($this->h, CURLINFO_COOKIELIST) as $l) { $f = explode("\t", $l); if (count($f) >= 7) $p[] = $f[5] . '=' . $f[6]; }
        return implode('; ', $p);
    }
    public function header(string $k): string { return implode(', ', $this->headers[strtolower($k)] ?? []); }
    public function csrf(): string {
        if (!preg_match('/name="csrf" value="([^"]+)"/', $this->body)) $this->get();
        return preg_match('/name="csrf" value="([^"]+)"/', $this->body, $m) ? $m[1] : '';
    }
    /** Envía una acción con el token CSRF de la página actual. */
    public function accion(string $action, array $data = [], bool $multipart = false): self {
        return $this->post(['action' => $action, 'csrf' => $this->csrf()] + $data, $multipart);
    }
}
function ingresar(string $email, ?string $empresa = null, string $clave = CLAVE): Cliente {
    global $base;
    $c = new Cliente($base);
    $c->get();
    $c->accion('login', ['email' => $email, 'password' => $clave]);
    if ($empresa !== null) $c->accion('company_select', ['empresa' => $empresa]);
    return $c;
}

// ---------- Acceso directo a las bases de la demo (para comprobar el efecto real) ----------
function db(string $empresa): PDO {
    global $priv;
    $f = $empresa === 'ox3' ? "$priv/gestion.sqlite" : "$priv/empresas/$empresa/gestion.sqlite";
    $p = new PDO('sqlite:' . $f, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $p->exec('PRAGMA busy_timeout=5000');
    return $p;
}
function val(string $empresa, string $sql, array $args = []): mixed { $s = db($empresa)->prepare($sql); $s->execute($args); return $s->fetchColumn(); }
function uploadsDir(string $empresa): string { global $priv; return $empresa === 'ox3' ? "$priv/uploads" : "$priv/empresas/$empresa/uploads"; }

// ---------- Registro de resultados ----------
$resultados = [];
function prueba(string $id, string $req, string $nombre, callable $fn): void {
    global $resultados;
    $t = microtime(true);
    try { $r = $fn(); $ok = $r === true || (is_array($r) && $r[0] === true); $det = is_array($r) ? (string) ($r[1] ?? '') : ''; }
    catch (Throwable $ex) { $ok = false; $det = 'Excepción: ' . $ex->getMessage(); }
    $ms = (int) round((microtime(true) - $t) * 1000);
    $resultados[] = compact('id', 'req', 'nombre', 'ok', 'det', 'ms');
    printf("%s %-6s %-40s %s%s\n", $ok ? '  OK ' : 'FALLA', $id, $req, $nombre, $det !== '' ? "  — $det" : '');
}
function erroresPhp(string $html): bool { return (bool) preg_match('/(Fatal error|Parse error|Warning:|Notice:|Deprecated:|Uncaught )/', $html); }
function pestañas(Cliente $c): array {
    preg_match_all('/[?&]tab=([a-z_]+)/', $c->get()->body, $m);
    return array_values(array_unique($m[1]));
}

echo "Pruebas funcionales y de seguridad · $base\n\n";

// ===== Ingreso y sesión =====
prueba('PA-01', 'RNF seguridad · OWASP A02', 'Cabeceras de seguridad en todas las respuestas', function () use ($base) {
    $c = (new Cliente($base))->get();
    $csp = $c->header('content-security-policy');
    $falta = [];
    if (!str_contains($csp, "script-src 'none'")) $falta[] = "CSP script-src 'none'";
    if (!str_contains($csp, "frame-ancestors 'none'")) $falta[] = 'CSP frame-ancestors';
    if ($c->header('x-content-type-options') !== 'nosniff') $falta[] = 'nosniff';
    if ($c->header('x-frame-options') !== 'DENY') $falta[] = 'X-Frame-Options';
    if ($c->header('referrer-policy') !== 'no-referrer') $falta[] = 'Referrer-Policy';
    if (!str_contains($c->header('cache-control'), 'no-store')) $falta[] = 'Cache-Control no-store';
    return [!$falta, $falta ? 'faltan: ' . implode(', ', $falta) : ''];
});
prueba('PA-02', 'RF-10 · OWASP A07', 'Cookie de sesión HttpOnly y SameSite=Strict', function () use ($base) {
    $ck = strtolower((new Cliente($base))->get()->header('set-cookie'));
    return str_contains($ck, 'httponly') && str_contains($ck, 'samesite=strict');
});
prueba('PA-03', 'RF-08, RF-10 · P-01', 'Ingreso del administrador muestra el selector con OX3 y MRM', function () {
    $c = ingresar('admin@demo.test');
    return str_contains($c->body, 'name="empresa"') && str_contains($c->body, 'value="ox3"') && str_contains($c->body, 'value="mrm"');
});
prueba('PA-04', 'RF-10 · OWASP A07', 'Una contraseña incorrecta no concede acceso', function () {
    $c = ingresar('admin@demo.test', null, 'Clave-Incorrecta-123');
    return [str_contains($c->body, 'Correo o contraseña incorrectos') && !str_contains($c->body, 'name="empresa"'), ''];
});
prueba('PA-05', 'RF-09 · OWASP A01', 'Sin sesión no se descargan documentos', function () use ($base) {
    $c = (new Cliente($base))->get('download=1');
    return [!str_contains($c->header('content-disposition'), 'attachment'), 'HTTP ' . $c->status];
});

// ===== Protección de formularios =====
prueba('PA-06', 'RNF-03 · OWASP A01', 'Un POST sin token CSRF se rechaza (403) y no guarda nada', function () {
    $c = ingresar('admin@demo.test', 'ox3');
    $antes = (int) val('ox3', 'SELECT COUNT(*) FROM projects');
    $c->post(['action' => 'add_project', 'name' => 'Proyecto sin CSRF']);
    $despues = (int) val('ox3', 'SELECT COUNT(*) FROM projects');
    return [$c->status === 403 && $antes === $despues, "HTTP {$c->status}"];
});
prueba('PA-07', 'RF-08 · contexto protegido', 'Un formulario abierto en MRM no se guarda si la sesión está en OX3', function () {
    $c = ingresar('admin@demo.test', 'ox3');
    $antes = (int) val('ox3', 'SELECT COUNT(*) FROM projects') + (int) val('mrm', 'SELECT COUNT(*) FROM projects');
    $c->accion('add_project', ['emp' => 'mrm', 'name' => 'Proyecto de otra pestaña']);
    $despues = (int) val('ox3', 'SELECT COUNT(*) FROM projects') + (int) val('mrm', 'SELECT COUNT(*) FROM projects');
    return [$antes === $despues && str_contains($c->body, 'No se guardó'), ''];
});

// ===== Separación entre empresas =====
$adm = ingresar('admin@demo.test', 'ox3');
$adm->get('tab=users');
$adm->accion('add_user', ['name' => 'Usuario solo MRM', 'email' => 'mrm@demo.test', 'password' => CLAVE, 'role' => 'editor', 'empresas' => ['mrm']]);
prueba('PA-08', 'RF-09 · P-13', 'El administrador crea un usuario con acceso solo a MRM', function () {
    $id = (int) val('ox3', 'SELECT id FROM users WHERE email=?', ['mrm@demo.test']);
    $emps = db('ox3')->query("SELECT empresa FROM user_companies WHERE user_id=$id")->fetchAll(PDO::FETCH_COLUMN);
    return [$id > 0 && $emps === ['mrm'], 'empresas: ' . implode(',', $emps)];
});
$mrm = ingresar('mrm@demo.test');
prueba('PA-09', 'RF-08 · OWASP A01', 'El usuario de MRM entra directo a MRM, sin selector ni datos de OX3', function () use ($mrm) {
    $h = $mrm->get()->body;
    return [!str_contains($h, 'value="ox3"') && !str_contains($h, 'Capacitaciones OX3 Chile SpA'), ''];
});
prueba('PA-10', 'RF-08 · OWASP A01', 'Elegir OX3 enviando el formulario a mano se rechaza', function () use ($mrm) {
    return str_contains($mrm->accion('company_select', ['empresa' => 'ox3'])->body, 'No tienes acceso a esa empresa');
});
prueba('PA-11', 'RF-08 · OWASP A01', 'Cambiar a OX3 por la dirección (?emp=ox3) no muestra OX3', function () use ($mrm) {
    return !str_contains($mrm->get('emp=ox3')->body, 'Capacitaciones OX3 Chile SpA');
});
prueba('PA-12', 'RF-08 · OWASP A01 (IDOR)', 'Pedir documentos por número desde MRM nunca entrega archivos de OX3', function () use ($mrm) {
    $ox3 = [];
    foreach (glob(uploadsDir('ox3') . '/*') ?: [] as $f) $ox3[hash_file('sha256', $f)] = true;
    $max = (int) val('ox3', 'SELECT COALESCE(MAX(id),0) FROM files') + 3;
    $fugas = [];
    for ($id = 1; $id <= $max; $id++) {
        $r = $mrm->get("download=$id");
        if (str_contains($r->header('content-disposition'), 'attachment') && isset($ox3[hash('sha256', $r->body)])) $fugas[] = $id;
    }
    return [count($ox3) > 0 && !$fugas, count($ox3) . " archivos de OX3 comparados, ids 1–$max" . ($fugas ? '; fugas: ' . implode(',', $fugas) : '')];
});

// ===== Roles =====
prueba('PA-13', 'RF-09 · P-04', 'El lector no puede crear proyectos', function () {
    $c = ingresar('lector@demo.test', 'ox3');
    $antes = (int) val('ox3', 'SELECT COUNT(*) FROM projects');
    $c->accion('add_project', ['name' => 'Proyecto del lector']);
    return $antes === (int) val('ox3', 'SELECT COUNT(*) FROM projects');
});
prueba('PA-14', 'RF-09 · OWASP A01', 'Ni el lector ni el editor pueden crear usuarios', function () {
    $antes = (int) val('ox3', 'SELECT COUNT(*) FROM users');
    foreach (['lector@demo.test', 'editor@demo.test'] as $i => $e)
        ingresar($e, 'ox3')->accion('add_user', ['name' => 'Intruso', 'email' => "intruso$i@demo.test", 'password' => CLAVE, 'role' => 'editor', 'empresas' => ['ox3', 'mrm']]);
    return $antes === (int) val('ox3', 'SELECT COUNT(*) FROM users');
});

// ===== Rendiciones y contabilidad =====
$rid = (int) val('ox3', "SELECT id FROM cc_rendiciones WHERE estado='Enviada' ORDER BY id LIMIT 1");
prueba('PA-15', 'RF-05 · OWASP A01', 'El editor no puede aprobar una rendición', function () use ($rid) {
    ingresar('editor@demo.test', 'ox3')->accion('cc_rend_review', ['id' => $rid, 'decision' => 'aprobar']);
    return [$rid > 0 && val('ox3', 'SELECT estado FROM cc_rendiciones WHERE id=?', [$rid]) === 'Enviada', "rendición $rid"];
});
prueba('PA-16', 'RF-05', 'Rechazar una rendición sin indicar motivo no se permite', function () use ($rid) {
    $c = ingresar('admin@demo.test', 'ox3')->accion('cc_rend_review', ['id' => $rid, 'decision' => 'rechazar', 'revision' => '']);
    return val('ox3', 'SELECT estado FROM cc_rendiciones WHERE id=?', [$rid]) === 'Enviada' && str_contains($c->body, 'motivo del rechazo');
});
prueba('PA-17', 'RF-05, RF-11 · P-10', 'El administrador aprueba la rendición y queda en la bitácora', function () use ($rid) {
    ingresar('admin@demo.test', 'ox3')->accion('cc_rend_review', ['id' => $rid, 'decision' => 'aprobar', 'revision' => 'Prueba automática']);
    $estado = val('ox3', 'SELECT estado FROM cc_rendiciones WHERE id=?', [$rid]);
    $aud = (int) val('ox3', "SELECT COUNT(*) FROM audit WHERE action='Aprobación de rendición'");
    return [$estado === 'Aprobada' && $aud > 0, "estado $estado"];
});
prueba('PA-18', 'RF-04, RF-13 · P-09', 'Un gasto repartido 50/50 entre dos centros guarda ambas mitades', function () {
    $cs = db('ox3')->query('SELECT id FROM cc_centers WHERE activo=1 ORDER BY id LIMIT 2')->fetchAll(PDO::FETCH_COLUMN);
    if (count($cs) < 2) return [false, 'la demo no tiene dos centros activos'];
    ingresar('editor@demo.test', 'ox3')->accion('cc_mov_save', ['tipo' => 'gasto', 'fecha' => date('Y-m-d'), 'monto' => '100000', 'iva' => '0',
        'descripcion' => 'Gasto repartido prueba automática', 'categoria' => 'Otros gastos', 'medio' => 'Transferencia', 'sp_center' => $cs, 'sp_pct' => ['50', '50'], 'sp_monto' => ['', '']]);
    $mid = (int) val('ox3', "SELECT id FROM cc_movs WHERE descripcion='Gasto repartido prueba automática'");
    $s = db('ox3')->query("SELECT center_id, monto FROM cc_splits WHERE mov_id=$mid ORDER BY center_id")->fetchAll(PDO::FETCH_KEY_PAIR);
    return [$mid > 0 && count($s) === 2 && array_sum($s) === 100000 && min($s) === 50000, 'repartos: ' . json_encode($s)];
});
prueba('PA-19', 'RF-04 · validación', 'Un gasto con IVA mayor o igual al total se rechaza', function () {
    $antes = (int) val('ox3', 'SELECT COUNT(*) FROM cc_movs');
    $c = ingresar('editor@demo.test', 'ox3')->accion('cc_mov_save', ['tipo' => 'gasto', 'fecha' => date('Y-m-d'), 'monto' => '1000', 'iva' => '1000', 'descripcion' => 'IVA inválido', 'categoria' => 'Otros gastos', 'medio' => 'Efectivo']);
    return $antes === (int) val('ox3', 'SELECT COUNT(*) FROM cc_movs') && str_contains($c->body, 'IVA debe ser menor');
});

// ===== Documentos =====
prueba('PA-20', 'RF-01 · OWASP A06', 'Un archivo con extensión .pdf pero contenido PHP se rechaza', function () {
    $tmp = tempnam(sys_get_temp_dir(), 'pa');
    file_put_contents($tmp, "<?php echo 'no'; ?>");
    $antes = (int) val('ox3', 'SELECT COUNT(*) FROM files');
    $c = ingresar('editor@demo.test', 'ox3');
    $c->accion('upload', ['p' => '0', 'f' => '0', 'category' => 'Otros', 'file[0]' => new CURLFile($tmp, 'application/pdf', 'factura.pdf')], true);
    unlink($tmp);
    return [$antes === (int) val('ox3', 'SELECT COUNT(*) FROM files') && str_contains($c->body, 'formato no permitido'), ''];
});
prueba('PA-21', 'RF-01 · P-06', 'Un PDF válido se carga y se puede descargar', function () {
    $tmp = tempnam(sys_get_temp_dir(), 'pa');
    $pdf = "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj 2 0 obj<</Type/Pages/Kids[]/Count 0>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n";
    file_put_contents($tmp, $pdf);
    $c = ingresar('editor@demo.test', 'ox3');
    $c->accion('upload', ['p' => '0', 'f' => '0', 'category' => 'Otros', 'file[0]' => new CURLFile($tmp, 'application/pdf', 'prueba-automatica.pdf')], true);
    unlink($tmp);
    $id = (int) val('ox3', "SELECT id FROM files WHERE name='prueba-automatica.pdf'");
    $d = $c->get("download=$id");
    return [$id > 0 && $d->body === $pdf, "id $id"];
});

// ===== Recorrido general =====
prueba('PA-22', 'Verificación general', 'Todas las pestañas de OX3 y MRM responden 200 sin errores PHP', function () {
    $mal = []; $n = 0;
    foreach (['ox3', 'mrm'] as $e) {
        $c = ingresar('admin@demo.test', $e);
        foreach (pestañas($c) as $t) { $n++; $r = $c->get("tab=$t"); if ($r->status !== 200 || erroresPhp($r->body)) $mal[] = "$e:$t ({$r->status})"; }
    }
    return [$n > 0 && !$mal, "$n pestañas" . ($mal ? '; con problemas: ' . implode(', ', $mal) : '')];
});
prueba('PA-23', 'RNF-01 · OWASP A02', 'Configuración, claves y bases no son accesibles por la web', function () use ($base) {
    $exp = [];
    foreach (['config.php', 'app.key', 'gestion.sqlite', '../private/config.php', 'private/config.php', 'audit.anchor', 'backups/'] as $p) {
        $h = curl_init($base . $p); curl_setopt_array($h, [CURLOPT_RETURNTRANSFER => true, CURLOPT_PATH_AS_IS => true]);
        $body = (string) curl_exec($h); $st = (int) curl_getinfo($h, CURLINFO_RESPONSE_CODE);
        if ($st === 200 && (str_contains($body, 'setup_key') || str_starts_with($body, 'SQLite format') || str_contains($body, '.ox3bak'))) $exp[] = $p;
    }
    return [!$exp, $exp ? 'expuestos: ' . implode(', ', $exp) : ''];
});

// ===== Bitácora y respaldos (por consola, como en el hosting) =====
function cli(array $args, array $env = []): array {
    global $priv;
    $cmd = array_merge([PHP_BINARY], $args);
    $p = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $priv, $env + getenv());
    $out = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
    return [proc_close($p), $out];
}
prueba('PA-24', 'RF-11 · OWASP A09', 'La bitácora encadenada de cada empresa está íntegra', function () use ($priv) {
    [$code, $out] = cli(["$priv/cron.php", 'verificar']);
    $ok = $code === 0 && substr_count($out, 'Bitácora: íntegra') === 2;
    return [$ok, trim(preg_replace('/\[[0-9: -]+\] /', '', str_replace("\n", ' · ', trim($out))))];
});
prueba('PA-25', 'RF-11 · OWASP A08', 'Alterar un registro de la bitácora se detecta', function () use ($priv) {
    $db = db('ox3');
    $id = (int) $db->query('SELECT MAX(id) FROM audit')->fetchColumn();
    $orig = (string) $db->query("SELECT detail FROM audit WHERE id=$id")->fetchColumn();
    $db->prepare('UPDATE audit SET detail=? WHERE id=?')->execute([$orig . ' (alterado)', $id]);
    [, $out] = cli(["$priv/cron.php", 'verificar']);
    $db->prepare('UPDATE audit SET detail=? WHERE id=?')->execute([$orig, $id]);
    $linea = trim(preg_replace('/^\[[0-9: -]+\] /', '', explode("\n", $out)[0] ?? ''));
    return [str_contains($linea, "#$id") && !str_contains($linea, 'íntegra'), $linea];
});
prueba('PA-26', 'RF-12 · OWASP A04', 'Se crea un respaldo cifrado y se verifica con su frase', function () use ($priv, $config) {
    [$c1, $o1] = cli(["$priv/cron.php", 'respaldo']);
    if ($c1 !== 0 || !preg_match('/Respaldo creado: (\S+)/', $o1, $m)) return [false, trim($o1)];
    $file = is_file($m[1]) ? $m[1] : (glob("$priv/backups/" . basename($m[1])) ?: glob("$priv/backups/*.ox3bak"))[0] ?? $m[1];
    [$c2, $o2] = cli(["$priv/respaldo.php", 'verificar', $file], ['OX3_BACKUP_KEY' => (string) $config['backup_key']]);
    [$c3] = cli(["$priv/respaldo.php", 'verificar', $file], ['OX3_BACKUP_KEY' => 'frase-incorrecta-de-prueba-123']);
    return [$c2 === 0 && $c3 !== 0, 'frase correcta: ' . ($c2 === 0 ? 'verifica' : 'falla') . '; frase incorrecta: ' . ($c3 !== 0 ? 'rechazada' : 'aceptada')];
});

prueba('PA-27', 'RF-01, RF-04 · OWASP A05 (XSS)', 'Texto con código HTML/JS se muestra escapado, no se ejecuta', function () {
    $x = '<script>alert(1)</script><img src=x onerror=alert(2)>';
    $c = ingresar('editor@demo.test', 'ox3');
    $c->accion('add_project', ['name' => 'XSS ' . $x, 'description' => $x]);
    $pid = (int) val('ox3', "SELECT id FROM projects WHERE name LIKE 'XSS %' ORDER BY id DESC LIMIT 1");
    $c->accion('cc_mov_save', ['tipo' => 'gasto', 'fecha' => date('Y-m-d'), 'monto' => '5000', 'iva' => '0', 'descripcion' => 'XSS ' . $x, 'categoria' => 'Otros gastos', 'medio' => 'Efectivo']);
    $mid = (int) val('ox3', "SELECT id FROM cc_movs WHERE descripcion LIKE 'XSS %' ORDER BY id DESC LIMIT 1");
    $crudo = 0; $escapado = 0;
    foreach (['', "p=$pid", "mov=$mid", 'tab=cc_movs'] as $q) {
        $h = $c->get($q)->body;
        $crudo += substr_count($h, '<script>alert(1)') + substr_count($h, '<img src=x onerror');
        $escapado += substr_count($h, '&lt;script&gt;alert(1)');
    }
    return [$pid > 0 && $mid > 0 && $crudo === 0 && $escapado > 0, "proyecto $pid y gasto $mid: $escapado apariciones escapadas, $crudo sin escapar"];
});

// ===== Correcciones de la revisión de la tesis (H-01, H-07, H-08) y concurrencia =====
prueba('PA-29', 'RF-04 · H-01', 'Un gasto sin categoría o sin medio de pago se rechaza y no se guarda', function () {
    $antes = (int) val('ox3', 'SELECT COUNT(*) FROM cc_movs');
    $c = ingresar('editor@demo.test', 'ox3');
    $base = ['tipo' => 'gasto', 'fecha' => date('Y-m-d'), 'monto' => '25000', 'iva' => '0', 'descripcion' => 'Gasto incompleto H-01'];
    $c->accion('cc_mov_save', $base + ['medio' => 'Efectivo']);
    $sinCat = str_contains($c->body, 'Elige la categoría');
    $c->accion('cc_mov_save', $base + ['categoria' => 'Otros gastos']);
    $sinMedio = str_contains($c->body, 'Elige el medio de pago');
    $c->accion('cc_mov_save', $base + ['categoria' => 'Otros gastos', 'medio' => 'Efectivo']);
    $despues = (int) val('ox3', 'SELECT COUNT(*) FROM cc_movs');
    return [$sinCat && $sinMedio && $despues === $antes + 1, "rechazos: categoría " . ($sinCat ? 'sí' : 'no') . ", medio " . ($sinMedio ? 'sí' : 'no') . "; guardados " . ($despues - $antes) . " de 3 intentos (control positivo: el completo sí se guarda)"];
});
prueba('PA-30', 'RF-04 · H-01', 'Ningún movimiento nuevo queda sin categoría ni medio de pago', function () {
    $n = (int) val('ox3', "SELECT COUNT(*) FROM cc_movs WHERE descripcion IN ('Gasto incompleto H-01','Gasto repartido prueba automática') AND (categoria='' OR medio='')");
    return [$n === 0, "$n movimientos de prueba incompletos"];
});
/** Crea y envía una rendición con un gasto, como el usuario indicado. Devuelve su id. */
function rendicionEnviada(Cliente $c, string $titulo): int {
    $c->accion('cc_rend_save', ['titulo' => $titulo, 'fecha' => date('Y-m-d'), 'responsable' => 'Prueba', 'fondo' => '10000']);
    $rid = (int) val('ox3', 'SELECT id FROM cc_rendiciones WHERE titulo=? ORDER BY id DESC LIMIT 1', [$titulo]);
    $c->accion('cc_mov_save', ['rend' => $rid, 'fecha' => date('Y-m-d'), 'monto' => '8000', 'iva' => '0', 'descripcion' => "Gasto de $titulo", 'categoria' => 'Alimentación', 'medio' => 'Efectivo']);
    $c->accion('cc_rend_send', ['id' => $rid]);
    return $rid;
}
prueba('PA-31', 'RF-05 · H-07', 'Único administrador: no aprueba su propia rendición sin justificación; con ella queda como autoaprobación', function () {
    $c = ingresar('admin@demo.test', 'ox3');
    $rid = rendicionEnviada($c, 'Rendición propia H-07 a');
    $c->accion('cc_rend_review', ['id' => $rid, 'decision' => 'aprobar', 'revision' => '']);
    $sinNota = val('ox3', 'SELECT estado FROM cc_rendiciones WHERE id=?', [$rid]);
    $c->accion('cc_rend_review', ['id' => $rid, 'decision' => 'aprobar', 'revision' => 'Único administrador; revisada con la gerencia']);
    $conNota = val('ox3', 'SELECT estado FROM cc_rendiciones WHERE id=?', [$rid]);
    $aud = (int) val('ox3', "SELECT COUNT(*) FROM audit WHERE action='Autoaprobación de rendición' AND detail LIKE ?", [val('ox3', 'SELECT numero FROM cc_rendiciones WHERE id=?', [$rid]) . '%']);
    return [$rid > 0 && $sinNota === 'Enviada' && $conNota === 'Aprobada' && $aud === 1, "sin justificación: $sinNota; con justificación: $conNota; registros de autoaprobación: $aud"];
});
prueba('PA-32', 'RF-05 · H-07', 'Con otro administrador activo, nadie aprueba su propia rendición; el otro sí puede', function () {
    $db = db('ox3');
    $db->prepare('INSERT INTO users(name,email,password,role,active) VALUES(?,?,?,?,1)')->execute(['Segundo Admin', 'admin2@demo.test', password_hash(CLAVE, PASSWORD_DEFAULT), 'admin']);
    $a2 = (int) $db->lastInsertId();
    try {
        $c = ingresar('admin@demo.test', 'ox3');
        $rid = rendicionEnviada($c, 'Rendición propia H-07 b');
        $c->accion('cc_rend_review', ['id' => $rid, 'decision' => 'aprobar', 'revision' => 'Intento con justificación']);
        $propia = val('ox3', 'SELECT estado FROM cc_rendiciones WHERE id=?', [$rid]);
        $msg = str_contains($c->body, 'debe aprobarla otro administrador');
        ingresar('admin2@demo.test', 'ox3')->accion('cc_rend_review', ['id' => $rid, 'decision' => 'aprobar', 'revision' => '']);
        $otro = val('ox3', 'SELECT estado FROM cc_rendiciones WHERE id=?', [$rid]);
        $rev = (int) val('ox3', 'SELECT reviewer FROM cc_rendiciones WHERE id=?', [$rid]);
    } finally { $db->prepare('UPDATE users SET active=0 WHERE id=?')->execute([$a2]); }
    return [$propia === 'Enviada' && $msg && $otro === 'Aprobada' && $rev === $a2, "intento propio: $propia; aprobación del otro administrador: $otro"];
});
prueba('PA-33', 'RF-11 · H-08 · OWASP A09', 'Una acción no permitida para el rol se rechaza y queda en la bitácora', function () {
    $antes = (int) val('ox3', "SELECT COUNT(*) FROM audit WHERE action='Acción denegada'");
    $c = ingresar('lector@demo.test', 'ox3')->accion('add_project', ['name' => 'Proyecto denegado H-08']);
    $e = ingresar('editor@demo.test', 'ox3')->accion('add_user', ['name' => 'Intruso H-08', 'email' => 'h08@demo.test', 'password' => CLAVE, 'role' => 'editor']);
    $despues = (int) val('ox3', "SELECT COUNT(*) FROM audit WHERE action='Acción denegada'");
    $guardado = (int) val('ox3', "SELECT COUNT(*) FROM projects WHERE name='Proyecto denegado H-08'") + (int) val('ox3', "SELECT COUNT(*) FROM users WHERE email='h08@demo.test'");
    $msg = str_contains($c->body, 'No tienes permiso') && str_contains($e->body, 'No tienes permiso');
    return [$despues - $antes === 2 && $guardado === 0 && $msg, ($despues - $antes) . ' registros de acción denegada; ' . $guardado . ' datos guardados'];
});
prueba('PA-34', 'RNF-08 · correlativos', 'Ocho rendiciones creadas en paralelo reciben números distintos y sin saltos', function () use ($base) {
    $n = 8; $cs = []; $mh = curl_multi_init(); $hs = [];
    for ($i = 0; $i < $n; $i++) $cs[] = ingresar('editor@demo.test', 'ox3');
    $antes = (int) val('ox3', 'SELECT COUNT(*) FROM cc_rendiciones');
    foreach ($cs as $i => $c) {
        $h = curl_init($base);
        curl_setopt_array($h, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_COOKIE => $c->cookie(), CURLOPT_POSTFIELDS => http_build_query(['action' => 'cc_rend_save', 'csrf' => $c->csrf(), 'titulo' => "Concurrencia $i", 'fecha' => date('Y-m-d'), 'responsable' => 'Prueba', 'fondo' => '0'])]);
        curl_multi_add_handle($mh, $h); $hs[] = $h;
    }
    $t = microtime(true);
    do { curl_multi_exec($mh, $act); curl_multi_select($mh); } while ($act);
    $ms = (int) round((microtime(true) - $t) * 1000);
    $nums = db('ox3')->query("SELECT numero FROM cc_rendiciones WHERE titulo LIKE 'Concurrencia %' ORDER BY numero")->fetchAll(PDO::FETCH_COLUMN);
    $sec = array_map(fn($x) => (int) substr($x, -4), $nums);
    $saltos = $sec ? (max($sec) - min($sec) + 1 - count($sec)) : -1;
    return [count($nums) === $n && count(array_unique($nums)) === $n && $saltos === 0 && (int) val('ox3', 'SELECT COUNT(*) FROM cc_rendiciones') === $antes + $n, count($nums) . " creadas, " . count(array_unique($nums)) . " números distintos, $saltos saltos, $ms ms"];
});

// ---------- H-13: tramo histórico sin sello (instalaciones cuyo sellado inicial falló) ----------
/** Convierte los primeros $k registros de la bitácora de OX3 en históricos sin sello y vuelve a sellar el resto, como en producción. Devuelve cómo restaurarla. */
function bitacoraConHistoricos(int $k): callable {
    global $priv, $config;
    $db = db('ox3');
    $orig = $db->query('SELECT id,prev,hash,detail FROM audit ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    $anchorFile = "$priv/audit.anchor"; $anchor = @file_get_contents($anchorFile);
    $c = trim((string) ($config['app_key'] ?? ''));
    $key = $c !== '' ? hash('sha256', $c, true) : hex2bin(trim((string) file_get_contents("$priv/app.key")));
    $sub = hash_hmac('sha256', 'audit', $key, true);
    $prev = '';
    foreach ($db->query('SELECT * FROM audit ORDER BY id')->fetchAll(PDO::FETCH_ASSOC) as $a) {
        if ((int) $a['id'] <= $k) { $db->prepare("UPDATE audit SET prev='',hash='' WHERE id=?")->execute([$a['id']]); continue; }
        $h = hash_hmac('sha256', implode("\x1f", [(string) $a['id'], (string) ($a['actor'] ?? ''), (string) $a['action'], (string) $a['detail'], (string) $a['created'], (string) ($a['ip'] ?? ''), $prev]), $sub);
        $db->prepare('UPDATE audit SET prev=?,hash=? WHERE id=?')->execute([$prev, $h, $a['id']]);
        $prev = $h; $last = (int) $a['id'];
    }
    file_put_contents($anchorFile, $last . ' ' . $prev);
    @unlink("$priv/audit.legacy");
    return function () use ($db, $orig, $anchorFile, $anchor, $priv) {
        $u = $db->prepare('UPDATE audit SET prev=?,hash=?,detail=? WHERE id=?');
        foreach ($orig as $r) $u->execute([$r['prev'], $r['hash'], $r['detail'], $r['id']]);
        if ($anchor !== false) file_put_contents($anchorFile, $anchor);
        @unlink("$priv/audit.legacy");
    };
}
function verificarOx3(): string { global $priv; [, $out] = cli(["$priv/cron.php", 'verificar']); return trim(preg_replace('/^\[[0-9: -]+\] /', '', explode("\n", $out)[0] ?? '')); }
$restaurarBitacora = null;
prueba('PA-35', 'RF-11 · H-13', 'Un tramo inicial sin sello se acepta solo contiguo desde el #1 y queda fijado en audit.legacy', function () use ($priv, &$restaurarBitacora) {
    $restaurarBitacora = bitacoraConHistoricos(5);
    $linea = verificarOx3();
    $pin = trim((string) @file_get_contents("$priv/audit.legacy"));
    return [str_contains($linea, 'íntegra') && str_starts_with($pin, '5 '), $linea . ' · audit.legacy: ' . substr($pin, 0, 14) . '…'];
});
prueba('PA-36', 'RF-11 · H-13 · OWASP A08', 'Con el tramo fijado, editar un histórico, vaciar el sello de un registro posterior o vaciar todo y borrar el ancla se detecta', function () use ($priv, &$restaurarBitacora) {
    $db = db('ox3'); $det = [];
    $d3 = (string) $db->query('SELECT detail FROM audit WHERE id=3')->fetchColumn();
    $db->prepare('UPDATE audit SET detail=? WHERE id=3')->execute([$d3 . ' (alterado)']);
    $det[] = verificarOx3();
    $db->prepare('UPDATE audit SET detail=? WHERE id=3')->execute([$d3]);
    $r6 = $db->query('SELECT prev,hash FROM audit WHERE id=6')->fetch(PDO::FETCH_ASSOC);
    $db->exec("UPDATE audit SET prev='',hash='' WHERE id=6");
    $det[] = verificarOx3();
    $db->prepare('UPDATE audit SET prev=?,hash=? WHERE id=6')->execute([$r6['prev'], $r6['hash']]);
    $todo = $db->query('SELECT id,prev,hash FROM audit')->fetchAll(PDO::FETCH_ASSOC); $anchor = file_get_contents("$priv/audit.anchor");
    $db->exec("UPDATE audit SET prev='',hash=''"); unlink("$priv/audit.anchor");
    $det[] = verificarOx3();
    $u = $db->prepare('UPDATE audit SET prev=?,hash=? WHERE id=?'); foreach ($todo as $t) $u->execute([$t['prev'], $t['hash'], $t['id']]); file_put_contents("$priv/audit.anchor", $anchor);
    $vuelve = verificarOx3();
    if ($restaurarBitacora) $restaurarBitacora();
    $final = verificarOx3();
    $ok = count(array_filter($det, fn($l) => !str_contains($l, 'íntegra'))) === 3 && str_contains($vuelve, 'íntegra') && str_contains($final, 'íntegra') && !is_file("$priv/audit.legacy");
    return [$ok, implode(' | ', $det) . ' · restaurada: ' . $final];
});

// ===== Al final: deja la IP de pruebas bloqueada por 15 minutos =====
prueba('PA-28', 'RF-10 · P-03 · OWASP A07', 'Tras 5 intentos fallidos se bloquea el ingreso, aun con la clave correcta', function () {
    for ($i = 0; $i < 5; $i++) ingresar('lector@demo.test', null, 'Clave-Incorrecta-' . $i);
    $c = ingresar('lector@demo.test');
    return [str_contains($c->body, 'Demasiados intentos') && !str_contains($c->body, 'Cerrar sesión'), ''];
});

// ---------- Resumen ----------
$ok = count(array_filter($resultados, fn($r) => $r['ok']));
$total = count($resultados);
echo "\nResultado: $ok de $total pruebas aprobadas.\n";
if ($informe) {
    $md = "# Resultados de las pruebas automatizadas\n\n";
    $md .= '- Fecha: ' . date('Y-m-d H:i') . ' (' . date_default_timezone_get() . ")\n";
    $md .= '- Entorno: demostración local con datos ficticios, PHP ' . PHP_VERSION . "\n";
    $md .= "- Resultado: **$ok de $total aprobadas**\n\n";
    $md .= "| ID | Requisito / referencia | Prueba | Resultado | Detalle | ms |\n| --- | --- | --- | :---: | --- | ---: |\n";
    foreach ($resultados as $r) $md .= "| {$r['id']} | {$r['req']} | {$r['nombre']} | " . ($r['ok'] ? '✅' : '❌') . ' | ' . str_replace('|', '\|', $r['det']) . " | {$r['ms']} |\n";
    file_put_contents($informe, $md);
    echo "Informe: $informe\n";
}
exit($ok === $total ? 0 : 1);
