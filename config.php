<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',

        'secure'   => (
            (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ||
            strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https'
        ),
    ]);

    session_start();
}

function env(string $key, ?string $default = null): ?string
{
    $value = getenv($key);

    return $value === false ? $default : $value;
}

function appDebug(): bool
{
    return filter_var(env('APP_DEBUG', 'false'), FILTER_VALIDATE_BOOLEAN);
}

function loadEnvFile(string $path): void
{
    if (!is_file($path) || !is_readable($path)) {
        return;
    }

    $lines = file(
        $path,
        FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES
    );

    if ($lines === false) {
        return;
    }

    foreach ($lines as $line) {

        $line = trim($line);

        if ($line === '') {
            continue;
        }

        if (str_starts_with($line, '#')) {
            continue;
        }

        if (!str_contains($line, '=')) {
            continue;
        }

        [$key, $value] = explode('=', $line, 2);

        $key = trim($key);
        $value = trim($value);

        if ($key === '') {
            continue;
        }

        if (
            strlen($value) >= 2 &&
            (
                ($value[0] === '"' && $value[strlen($value) - 1] === '"') ||
                ($value[0] === "'" && $value[strlen($value) - 1] === "'")
            )
        ) {
            $value = substr($value, 1, -1);
        }

        if (getenv($key) === false) {
            putenv($key . '=' . $value);
        }
    }
}

loadEnvFile(__DIR__ . DIRECTORY_SEPARATOR . '.env');

ini_set('display_errors', appDebug() ? '1' : '0');
ini_set('log_errors', '1');

set_exception_handler(function (Throwable $e): void {
    error_log('[hotel] Uncaught ' . get_class($e) . ': ' . $e->getMessage());

    if (!headers_sent()) {
        http_response_code(500);
    }

    exit(
        appDebug()
            ? '<pre>' . htmlspecialchars($e->getMessage(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</pre>'
            : 'Something went wrong. Please try again later.'
    );
});

function isNeonHost(string $host): bool
{
    $host = strtolower(trim($host));

    return $host !== '' && str_ends_with($host, '.neon.tech');
}

function neonEndpointIdFromHost(string $host): ?string
{
    if (!isNeonHost($host)) {
        return null;
    }

    $firstLabel = explode('.', strtolower($host), 2)[0] ?? '';
    $endpointId = preg_replace('/-pooler$/', '', $firstLabel);

    if (
        $endpointId === null ||
        $endpointId === '' ||
        !str_starts_with($endpointId, 'ep-')
    ) {
        return null;
    }

    return $endpointId;
}

function stripNeonEndpointPasswordPrefix(string $password): string
{
    return preg_replace(
        '/^endpoint=ep-[A-Za-z0-9-]+[;$]/',
        '',
        $password,
        1
    ) ?? $password;
}

function withNeonEndpointPassword(
    string $endpointId,
    string $password
): string {
    return 'endpoint=' . $endpointId . ';' . $password;
}

function buildPdoDsn(): array
{
    $databaseUrl = env('DATABASE_URL');

    if ($databaseUrl !== null && trim($databaseUrl) !== '') {
        $databaseUrl = trim($databaseUrl);

        if (
            !str_starts_with($databaseUrl, 'postgresql://') &&
            !str_starts_with($databaseUrl, 'postgres://')
        ) {
            throw new RuntimeException(
                'DATABASE_URL must start with postgresql:// or postgres://'
            );
        }

        $parts = parse_url($databaseUrl);

        if ($parts === false) {
            throw new RuntimeException('Invalid DATABASE_URL format.');
        }

        if (empty($parts['host'])) {
            throw new RuntimeException('DATABASE_URL is missing the database host.');
        }

        if (empty($parts['path'])) {
            throw new RuntimeException('DATABASE_URL is missing the database name.');
        }

        $host = (string)$parts['host'];
        $port = isset($parts['port']) ? (string)$parts['port'] : '5432';
        $db = rawurldecode(ltrim((string)$parts['path'], '/'));
        $user = isset($parts['user']) ? rawurldecode((string)$parts['user']) : '';
        $pass = isset($parts['pass']) ? rawurldecode((string)$parts['pass']) : '';

        if ($user === '') {
            throw new RuntimeException('DATABASE_URL is missing the database username.');
        }

        $endpointId = neonEndpointIdFromHost($host);

        if ($endpointId !== null) {
            $pass = stripNeonEndpointPasswordPrefix($pass);
        }

        if (
            $pass === '' ||
            str_contains(strtoupper($pass), 'YOUR_PASSWORD') ||
            str_contains(strtoupper($pass), 'YOUR_NEON_PASSWORD') ||
            str_contains(strtoupper($pass), 'CHANGE_ME')
        ) {
            throw new RuntimeException(
                'DATABASE_URL does not contain a real database password. ' .
                'Replace YOUR_PASSWORD/CHANGE_ME in .env with the password from Neon.'
            );
        }

        $query = [];
        if (!empty($parts['query'])) {
            parse_str((string)$parts['query'], $query);
        }

        $sslmode = isset($query['sslmode']) && is_string($query['sslmode'])
            ? strtolower($query['sslmode'])
            : 'require';

        $allowedSslModes = [
            'disable', 'allow', 'prefer', 'require', 'verify-ca', 'verify-full'
        ];

        if (!in_array($sslmode, $allowedSslModes, true)) {
            $sslmode = 'require';
        }

        $dsn =
            'pgsql:' .
            'host=' . $host . ';' .
            'port=' . $port . ';' .
            'dbname=' . $db . ';' .
            'sslmode=' . $sslmode;

        return [
            $dsn,
            $user,
            $pass,
            $endpointId,
        ];
    }

    $host = env('PGHOST', env('DB_HOST', 'localhost'));
    $port = env('PGPORT', env('DB_PORT', '5432'));
    $db = env('PGDATABASE', env('DB_NAME', 'hotel'));
    $user = env('PGUSER', env('DB_USER', 'postgres'));
    $pass = env('PGPASSWORD', env('DB_PASS', ''));
    $sslmode = strtolower((string)env('PGSSLMODE', 'prefer'));

    $allowedSslModes = [
        'disable', 'allow', 'prefer', 'require', 'verify-ca', 'verify-full'
    ];

    if (!in_array($sslmode, $allowedSslModes, true)) {
        $sslmode = 'prefer';
    }

    $dsn =
        'pgsql:' .
        'host=' . $host . ';' .
        'port=' . $port . ';' .
        'dbname=' . $db . ';' .
        'sslmode=' . $sslmode;

    return [
        $dsn,
        (string)$user,
        (string)$pass,
        null,
    ];
}

final class DbResult
{
    private array $rows;

    private int $index = 0;

    public function __construct(PDOStatement $statement)
    {
        $this->rows = $statement->fetchAll(
            PDO::FETCH_BOTH
        );
    }

    public function fetch_assoc(): array|false
    {
        if (!isset($this->rows[$this->index])) {
            return false;
        }

        $row = $this->rows[$this->index++];

        $assoc = [];

        foreach ($row as $key => $value) {

            if (is_string($key)) {
                $assoc[$key] = $value;
            }
        }

        return $assoc;
    }

    public function fetch_array(): array|false
    {
        if (!isset($this->rows[$this->index])) {
            return false;
        }

        return $this->rows[$this->index++];
    }

    public function num_rows(): int
    {
        return count($this->rows);
    }
}

final class DbStatement
{
    private PDOStatement $statement;

    private array $bound = [];

    public function __construct(
        PDO $pdo,
        string $sql
    ) {
        $this->statement = $pdo->prepare($sql);

        if ($this->statement === false) {
            throw new RuntimeException(
                'Failed to prepare SQL statement.'
            );
        }
    }

    public function bind_param(
        string $types,
        &...$vars
    ): void {

        foreach ($vars as $i => &$value) {

            $type = $types[$i] ?? 's';

            $pdoType = match ($type) {

                'i' => PDO::PARAM_INT,

                'b' => PDO::PARAM_BOOL,

                default => PDO::PARAM_STR,
            };

            $this->statement->bindValue(
                $i + 1,
                $value,
                $pdoType
            );

            $this->bound[$i + 1] = $value;
        }
    }

    public function execute(
        ?array $params = null
    ): bool {

        if ($params === null) {
            return $this->statement->execute();
        }

        return $this->statement->execute($params);
    }

    public function get_result(): DbResult
    {
        return new DbResult(
            $this->statement
        );
    }

    public function affected_rows(): int
    {
        return $this->statement->rowCount();
    }
}

final class DbConnection
{
    private PDO $pdo;

    private ?string $lastError = null;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function prepare(
        string $sql
    ): DbStatement {

        return new DbStatement(
            $this->pdo,
            $sql
        );
    }

    public function query(
        string $sql
    ): DbResult|bool {

        try {

            $stmt = $this->pdo->query($sql);

            if ($stmt === false) {
                return false;
            }

            return new DbResult($stmt);

        } catch (Throwable $e) {

            $this->lastError =
                $e->getMessage();

            return false;
        }
    }

    public function begin_transaction(): bool
    {
        return $this->pdo->beginTransaction();
    }

    public function commit(): bool
    {
        return $this->pdo->commit();
    }

    public function rollback(): bool
    {
        return $this->pdo->rollBack();
    }

    public function quote(
        string $value
    ): string {

        return $this->pdo->quote($value);
    }

    public function error(): string
    {
        return $this->lastError ?? '';
    }

    public function pdo(): PDO
    {
        return $this->pdo;
    }
}

try {

    if (!extension_loaded('pdo_pgsql')) {

        throw new RuntimeException(
            'pdo_pgsql extension is not enabled in XAMPP PHP.'
        );
    }

    [$dsn, $user, $pass, $neonEndpointId] =
        buildPdoDsn();

    $pdoOptions = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,

        PDO::ATTR_EMULATE_PREPARES => true,
    ];

    try {
        $pdo = new PDO(
            $dsn,
            $user,
            $pass,
            $pdoOptions
        );
    } catch (PDOException $firstError) {
        $message = $firstError->getMessage();

        $isNeonSniError =
            $neonEndpointId !== null &&
            stripos($message, 'endpoint id is not specified') !== false;

        if (!$isNeonSniError) {
            throw $firstError;
        }

        $fallbackPassword = withNeonEndpointPassword(
            $neonEndpointId,
            $pass
        );

        try {
            $pdo = new PDO(
                $dsn,
                $user,
                $fallbackPassword,
                $pdoOptions
            );
        } catch (PDOException $fallbackError) {
            throw new RuntimeException(
                'Neon SNI fallback was applied, but the database connection still failed: ' .
                $fallbackError->getMessage(),
                0,
                $fallbackError
            );
        }
    }

    $conn = new DbConnection($pdo);

} catch (Throwable $e) {

    http_response_code(500);

    error_log('[hotel] Database connection failed: ' . $e->getMessage());

    $detail = appDebug()
        ? '<p><strong>Actual error:</strong></p>' .
          '<pre style="background:#f5f5f5;padding:15px;border-radius:8px;white-space:pre-wrap;">' .
          htmlspecialchars($e->getMessage(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') .
          '</pre>'
        : '<p>The service is temporarily unavailable. Please try again in a moment.</p>';

    exit(
        '<!DOCTYPE html><html><head><meta charset="UTF-8">' .
        '<title>Service unavailable</title></head>' .
        '<body style="font-family:Arial,sans-serif;padding:30px">' .
        '<h2>Database connection failed</h2>' . $detail .
        '</body></html>'
    );
}

function db_query(
    DbConnection $conn,
    string $sql
): DbResult|bool {

    return $conn->query($sql);
}

function db_fetch_assoc(
    DbResult $result
): array|false {

    return $result->fetch_assoc();
}

function db_fetch_array(
    DbResult $result
): array|false {

    return $result->fetch_array();
}

function db_num_rows(
    DbResult $result
): int {

    return $result->num_rows();
}

function db_error(
    DbConnection $conn
): string {

    return $conn->error();
}

function db_escape(
    DbConnection $conn,
    string $value
): string {

    return str_replace(
        "'",
        "''",
        $value
    );
}

function ensureSchema(DbConnection $conn): void
{
    // เช็คจาก information_schema ก่อน (อ่านอย่างเดียว ไม่ล็อกตาราง)
    // รัน ALTER TABLE เฉพาะเมื่อ column ยังขาดจริง
    $chk = $conn->pdo()->query(
        "SELECT COUNT(*) FROM information_schema.columns
         WHERE table_schema = current_schema() AND table_name = 'orders'
           AND column_name IN ('guest_name','guest_email','guests')"
    );
    if ((int)$chk->fetchColumn() >= 3) {
        return;
    }

    $conn->pdo()->exec(
        'ALTER TABLE orders ADD COLUMN IF NOT EXISTS guest_name VARCHAR(100);' .
        'ALTER TABLE orders ADD COLUMN IF NOT EXISTS guest_email VARCHAR(255);' .
        'ALTER TABLE orders ADD COLUMN IF NOT EXISTS guests INTEGER NOT NULL DEFAULT 1;'
    );
}

function bookingErrorMessage(Throwable $e): string
{
    $m = $e->getMessage();

    if ($e instanceof RuntimeException) {
        return $m;
    }

    return 'บันทึกการจองไม่สำเร็จ กรุณาลองใหม่อีกครั้ง';
}

$_SESSION['cart'] ??= [];

function e(
    ?string $value
): string {

    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

function requireLogin(): void
{
    if (empty($_SESSION['Username'])) {

        header(
            'Location: loginhotel.php'
        );

        exit;
    }
}

function requireAdmin(): void
{
    if (
        empty($_SESSION['Username']) ||
        ($_SESSION['status'] ?? '') !== 'admin'
    ) {

        header(
            'Location: loginhotel.php'
        );

        exit;
    }
}

function csrfToken(): string
{
    if (!isset($_SESSION['csrf'])) {

        $_SESSION['csrf'] =
            bin2hex(
                random_bytes(32)
            );
    }

    return $_SESSION['csrf'];
}

function verifyCsrf(): void
{
    $sessionToken =
        $_SESSION['csrf'] ?? '';

    $postedToken =
        $_POST['csrf'] ?? '';

    if (
        !is_string($postedToken) ||
        !is_string($sessionToken) ||
        !hash_equals(
            $sessionToken,
            $postedToken
        )
    ) {

        http_response_code(419);

        exit(
            'Invalid request token.'
        );
    }
}