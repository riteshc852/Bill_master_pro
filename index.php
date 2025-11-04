<?php
declare(strict_types=1);

// Basic front controller and router for BillMaster Pro (PHP)

// CORS and JSON headers
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// Autoload simple src classes
spl_autoload_register(function ($class) {
    $baseDir = __DIR__ . '/src/';
    $file = $baseDir . str_replace('\\', '/', $class) . '.php';
    if (file_exists($file)) {
        require_once $file;
    }
});

require_once __DIR__ . '/src/helpers.php';

// Serve static files from public/
$publicPath = __DIR__ . '/public';
$requestUri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
// Polyfill for PHP < 8
if (!function_exists('str_starts_with')) {
    function str_starts_with(string $haystack, string $needle): bool {
        return strncmp($haystack, $needle, strlen($needle)) === 0;
    }
}
if ($requestUri === '/' || $requestUri === '' || $requestUri === '/index.html') {
    // fall through to serve SPA or index
} else {
    $staticFile = realpath($publicPath . $requestUri);
    if ($staticFile && str_starts_with($staticFile, realpath($publicPath)) && is_file($staticFile)) {
        return readfile($staticFile);
    }
}

// Initialize core services
$config = [
    'db_path' => __DIR__ . '/storage/database.sqlite',
    'jwt_secret' => getenv('JWT_SECRET') ?: 'your-secret-key-change-this',
];

if (!is_dir(__DIR__ . '/storage')) {
    mkdir(__DIR__ . '/storage', 0777, true);
}

$db = new \Core\Database($config['db_path']);
$db->migrate();
$jwt = new \Core\Jwt($config['jwt_secret']);
$router = new \Core\Router();

// Helpers for auth middleware
$authRequired = function(array $roles = []) use ($jwt) {
    $authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    if (!preg_match('/Bearer\s+(.*)/i', $authHeader, $m)) {
        json_response(['message' => 'Access token required'], 401);
    }
    $payload = $jwt->verify($m[1]);
    if ($payload === null) {
        json_response(['message' => 'Invalid or expired token'], 403);
    }
    if ($roles && (!isset($payload['role']) || !in_array($payload['role'], $roles, true))) {
        json_response(['message' => 'Insufficient permissions'], 403);
    }
    return $payload;
};

// Routes
$router->post('/api/auth/login', function() use ($db, $jwt) {
    $body = json_body();
    $username = trim((string)($body['username'] ?? ''));
    $password = (string)($body['password'] ?? '');
    if ($username === '' || $password === '') {
        json_response(['message' => 'Username and password required'], 400);
    }
    $stmt = $db->pdo()->prepare('SELECT id, username, password, full_name as fullName, role, status FROM users WHERE username = :u');
    $stmt->execute([':u' => $username]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$user) {
        json_response(['message' => 'Invalid credentials'], 401);
    }
    // Match demo behavior: allow plain text check for the three demo users
    $demo = (
        ($username === 'admin' && $password === 'admin123') ||
        ($username === 'manager' && $password === 'manager123') ||
        ($username === 'cashier' && $password === 'cashier123')
    );
    $validPassword = $demo || password_verify($password, $user['password'] ?? '');
    if (!$validPassword) {
        json_response(['message' => 'Invalid credentials'], 401);
    }
    $token = $jwt->sign([
        'id' => (int)$user['id'],
        'username' => $user['username'],
        'role' => $user['role'],
        'fullName' => $user['fullName'],
        'exp' => time() + 24 * 3600,
    ]);
    json_response([
        'message' => 'Login successful',
        'token' => $token,
        'user' => [
            'id' => (int)$user['id'],
            'username' => $user['username'],
            'fullName' => $user['fullName'],
            'role' => $user['role'],
        ],
    ]);
});

$router->post('/api/auth/logout', function() use ($authRequired) {
    $authRequired();
    json_response(['message' => 'Logout successful']);
});

// Users
$router->get('/api/users', function() use ($db, $authRequired) {
    $authRequired(['admin']);
    $rows = $db->pdo()->query('SELECT id, username, full_name as fullName, role, status FROM users ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    json_response($rows);
});

$router->post('/api/users', function() use ($db, $authRequired) {
    $authRequired(['admin']);
    $b = json_body();
    foreach (['username','password','fullName','role'] as $f) {
        if (!isset($b[$f]) || $b[$f] === '') json_response(['message' => 'All fields required'], 400);
    }
    $exists = $db->pdo()->prepare('SELECT 1 FROM users WHERE username = :u');
    $exists->execute([':u' => $b['username']]);
    if ($exists->fetch()) json_response(['message' => 'Username already exists'], 409);
    $stmt = $db->pdo()->prepare('INSERT INTO users(username, password, full_name, role, status) VALUES (:u, :p, :f, :r, :s)');
    $stmt->execute([
        ':u' => $b['username'],
        ':p' => password_hash((string)$b['password'], PASSWORD_BCRYPT),
        ':f' => $b['fullName'],
        ':r' => $b['role'],
        ':s' => 'active',
    ]);
    $id = (int)$db->pdo()->lastInsertId();
    json_response(['message' => 'User created successfully', 'user' => ['id'=>$id,'username'=>$b['username'],'fullName'=>$b['fullName'],'role'=>$b['role'],'status'=>'active']], 201);
});

$router->put('/api/users/(\\d+)', function($id) use ($db, $authRequired) {
    $authRequired(['admin']);
    $b = json_body();
    $stmt = $db->pdo()->prepare('UPDATE users SET full_name = COALESCE(:f, full_name), role = COALESCE(:r, role), status = COALESCE(:s, status) WHERE id = :id');
    $stmt->execute([':f'=>$b['fullName']??null, ':r'=>$b['role']??null, ':s'=>$b['status']??null, ':id'=>(int)$id]);
    $sel = $db->pdo()->prepare('SELECT id, username, full_name as fullName, role, status FROM users WHERE id = :id');
    $sel->execute([':id'=>(int)$id]);
    $user = $sel->fetch(PDO::FETCH_ASSOC);
    if (!$user) json_response(['message'=>'User not found'], 404);
    json_response(['message'=>'User updated successfully','user'=>$user]);
});

$router->delete('/api/users/(\\d+)', function($id) use ($db, $authRequired, $jwt) {
    $claims = $authRequired(['admin']);
    if ((int)$id === (int)$claims['id']) json_response(['message'=>'Cannot delete your own account'], 400);
    $stmt = $db->pdo()->prepare('DELETE FROM users WHERE id = :id');
    $stmt->execute([':id'=>(int)$id]);
    if ($stmt->rowCount() === 0) json_response(['message'=>'User not found'], 404);
    json_response(['message'=>'User deleted successfully']);
});

// Products
$router->get('/api/products', function() use ($db, $authRequired) {
    $authRequired();
    $rows = $db->pdo()->query('SELECT id, sku, name, category, price, stock, cost FROM products ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    json_response($rows);
});

$router->get('/api/products/(\\d+)', function($id) use ($db, $authRequired) {
    $authRequired();
    $sel = $db->pdo()->prepare('SELECT id, sku, name, category, price, stock, cost FROM products WHERE id = :id');
    $sel->execute([':id'=>(int)$id]);
    $p = $sel->fetch(PDO::FETCH_ASSOC);
    if (!$p) json_response(['message'=>'Product not found'], 404);
    json_response($p);
});

$router->post('/api/products', function() use ($db, $authRequired) {
    $authRequired(['admin','manager']);
    $b = json_body();
    foreach (['sku','name','category','price','stock'] as $f) { if (!isset($b[$f])) json_response(['message'=>'All fields required'], 400); }
    $exists = $db->pdo()->prepare('SELECT 1 FROM products WHERE sku = :s');
    $exists->execute([':s'=>$b['sku']]);
    if ($exists->fetch()) json_response(['message'=>'SKU already exists'], 409);
    $cost = isset($b['cost']) ? (float)$b['cost'] : ((float)$b['price'] * 0.8);
    $stmt = $db->pdo()->prepare('INSERT INTO products(sku,name,category,price,stock,cost) VALUES (:s,:n,:c,:p,:st,:co)');
    $stmt->execute([':s'=>$b['sku'],':n'=>$b['name'],':c'=>$b['category'],':p'=>(float)$b['price'],':st'=>(int)$b['stock'],':co'=>$cost]);
    $id = (int)$db->pdo()->lastInsertId();
    json_response(['message'=>'Product created successfully','product'=>['id'=>$id]+$b+['cost'=>$cost]], 201);
});

$router->put('/api/products/(\\d+)', function($id) use ($db, $authRequired) {
    $authRequired(['admin','manager']);
    $b = json_body();
    $sel = $db->pdo()->prepare('SELECT * FROM products WHERE id = :id');
    $sel->execute([':id'=>(int)$id]);
    $cur = $sel->fetch(PDO::FETCH_ASSOC);
    if (!$cur) json_response(['message'=>'Product not found'], 404);
    $stmt = $db->pdo()->prepare('UPDATE products SET name = :n, category = :c, price = :p, stock = :st, cost = :co WHERE id = :id');
    $stmt->execute([
        ':n'=>$b['name'] ?? $cur['name'],
        ':c'=>$b['category'] ?? $cur['category'],
        ':p'=> isset($b['price']) ? (float)$b['price'] : (float)$cur['price'],
        ':st'=> isset($b['stock']) ? (int)$b['stock'] : (int)$cur['stock'],
        ':co'=> isset($b['cost']) ? (float)$b['cost'] : (float)$cur['cost'],
        ':id'=>(int)$id,
    ]);
    $sel->execute([':id'=>(int)$id]);
    $updated = $sel->fetch(PDO::FETCH_ASSOC);
    json_response(['message'=>'Product updated successfully','product'=>$updated]);
});

$router->delete('/api/products/(\\d+)', function($id) use ($db, $authRequired) {
    $authRequired(['admin','manager']);
    $del = $db->pdo()->prepare('DELETE FROM products WHERE id = :id');
    $del->execute([':id'=>(int)$id]);
    if ($del->rowCount() === 0) json_response(['message'=>'Product not found'], 404);
    json_response(['message'=>'Product deleted successfully']);
});

// Invoices
$router->get('/api/invoices', function() use ($db, $authRequired) {
    $authRequired();
    $rows = $db->pdo()->query('SELECT id, invoice_no as id_str, date, customer, amount, status FROM invoices ORDER BY date DESC, id DESC')->fetchAll(PDO::FETCH_ASSOC);
    // Map to original shape: id as string
    $out = [];
    foreach ($rows as $r) {
        $out[] = [
            'id' => $r['id_str'],
            'date' => $r['date'],
            'customer' => $r['customer'],
            'amount' => (float)$r['amount'],
            'status' => $r['status'],
        ];
    }
    json_response($out);
});

$router->post('/api/invoices', function() use ($db, $authRequired, $jwt) {
    $claims = $authRequired();
    $b = json_body();
    if (!isset($b['customer']) || !isset($b['items']) || !is_array($b['items']) || count($b['items']) === 0) {
        json_response(['message'=>'Invalid invoice data'], 400);
    }
    // Validate stock
    foreach ($b['items'] as $item) {
        $sel = $db->pdo()->prepare('SELECT stock, price, cost FROM products WHERE id = :id');
        $sel->execute([':id'=>(int)$item['id']]);
        $p = $sel->fetch(PDO::FETCH_ASSOC);
        if (!$p) json_response(['message'=>'Product not found: '.$item['id']], 404);
        if ((int)$p['stock'] < (int)$item['quantity']) {
            json_response(['message'=>'Insufficient stock for item '.$item['id'].'. Available: '.$p['stock']], 400);
        }
    }
    // Update stock
    $upd = $db->pdo()->prepare('UPDATE products SET stock = stock - :q WHERE id = :id');
    foreach ($b['items'] as $item) {
        $upd->execute([':q'=>(int)$item['quantity'], ':id'=>(int)$item['id']]);
    }
    $invoiceNo = 'INV' . substr((string)time(), -6);
    $stmt = $db->pdo()->prepare('INSERT INTO invoices(invoice_no, date, customer, subtotal, discount, tax, amount, status, created_by) VALUES (:no, :d, :c, :sub, :disc, :tax, :amt, :st, :cb)');
    $stmt->execute([
        ':no'=>$invoiceNo,
        ':d'=> date('Y-m-d'),
        ':c'=>$b['customer'],
        ':sub'=> (float)($b['subtotal'] ?? 0),
        ':disc'=> (float)($b['discount'] ?? 0),
        ':tax'=> (float)($b['tax'] ?? 0),
        ':amt'=> (float)($b['total'] ?? 0),
        ':st'=> 'Paid',
        ':cb'=> $claims['username'] ?? 'system',
    ]);
    $invId = (int)$db->pdo()->lastInsertId();
    $itemIns = $db->pdo()->prepare('INSERT INTO invoice_items(invoice_id, product_id, name, price, quantity) VALUES (:iid,:pid,:n,:p,:q)');
    foreach ($b['items'] as $item) {
        $itemIns->execute([':iid'=>$invId, ':pid'=>(int)$item['id'], ':n'=>$item['name'], ':p'=>(float)$item['price'], ':q'=>(int)$item['quantity']]);
    }
    json_response(['message'=>'Invoice created successfully', 'invoice'=>[
        'id'=>$invoiceNo,
        'date'=>date('Y-m-d'),
        'customer'=>$b['customer'],
        'items'=>$b['items'],
        'subtotal'=>(float)($b['subtotal'] ?? 0),
        'discount'=>(float)($b['discount'] ?? 0),
        'tax'=>(float)($b['tax'] ?? 0),
        'amount'=>(float)($b['total'] ?? 0),
        'status'=>'Paid',
        'createdBy'=>$claims['username'] ?? 'system',
    ]], 201);
});

// Reports
$router->get('/api/reports/dashboard', function() use ($db, $authRequired) {
    $authRequired();
    $today = date('Y-m-d');
    $thisMonth = date('Y-m');
    $todaysSales = (float)$db->pdo()->query("SELECT COALESCE(SUM(amount),0) FROM invoices WHERE status='Paid' AND date = '$today'")->fetchColumn();
    $thisMonthsSales = (float)$db->pdo()->query("SELECT COALESCE(SUM(amount),0) FROM invoices WHERE status='Paid' AND substr(date,1,7) = '$thisMonth'")->fetchColumn();
    $totalProducts = (int)$db->pdo()->query('SELECT COUNT(*) FROM products')->fetchColumn();
    $lowStockItems = (int)$db->pdo()->query('SELECT COUNT(*) FROM products WHERE stock < 10')->fetchColumn();
    json_response([
        'todaysSales'=>$todaysSales,
        'thisMonthsSales'=>$thisMonthsSales,
        'totalProducts'=>$totalProducts,
        'lowStockItems'=>$lowStockItems,
    ]);
});

$router->get('/api/reports/sales', function() use ($db, $authRequired) {
    $authRequired();
    $period = $_GET['period'] ?? 'monthly';
    $start = $_GET['startDate'] ?? null;
    $end = $_GET['endDate'] ?? null;
    $where = "WHERE status='Paid'";
    $params = [];
    if ($start && $end) {
        $where .= ' AND date >= :s AND date <= :e';
        $params[':s'] = $start; $params[':e'] = $end;
    }
    $stmt = $db->pdo()->prepare("SELECT id, invoice_no, date, amount FROM invoices $where ORDER BY date DESC");
    $stmt->execute($params);
    $invoices = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $totalSales = 0.0; $totalTransactions = 0; $totalItems = 0; $totalProfit = 0.0;
    foreach ($invoices as $inv) {
        $totalSales += (float)$inv['amount'];
        $totalTransactions += 1;
        $items = $db->pdo()->prepare('SELECT product_id, price, quantity FROM invoice_items WHERE invoice_id = :iid');
        $items->execute([':iid'=>(int)$inv['id']]);
        foreach ($items->fetchAll(PDO::FETCH_ASSOC) as $it) {
            $totalItems += (int)$it['quantity'];
            $prod = $db->pdo()->prepare('SELECT cost FROM products WHERE id = :pid');
            $prod->execute([':pid'=>(int)$it['product_id']]);
            $cost = (float)($prod->fetchColumn() ?: ($it['price'] * 0.8));
            $totalProfit += (($it['price'] - $cost) * $it['quantity']);
        }
    }
    json_response([
        'totalSales'=>$totalSales,
        'totalProfit'=>$totalProfit,
        'totalTransactions'=>$totalTransactions,
        'totalItems'=>$totalItems,
        'period'=>$period,
        'data'=>array_map(function($i){ return ['id'=>$i['invoice_no'], 'date'=>$i['date'], 'amount'=>(float)$i['amount']]; }, $invoices)
    ]);
});

// Backup and restore
$router->get('/api/backup', function() use ($db, $authRequired) {
    $authRequired(['admin']);
    $products = $db->pdo()->query('SELECT id, sku, name, category, price, stock, cost FROM products ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    $users = $db->pdo()->query('SELECT id, username, full_name as fullName, role, status FROM users ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    $inv = $db->pdo()->query('SELECT invoice_no as id, date, customer, amount, status FROM invoices ORDER BY date DESC')->fetchAll(PDO::FETCH_ASSOC);
    header('Content-Type: application/json');
    header('Content-Disposition: attachment; filename=billmaster-backup-'.date('Y-m-d').'.json');
    echo json_encode(['products'=>$products,'invoices'=>$inv,'users'=>$users,'timestamp'=>date(DATE_ATOM),'version'=>'1.0']);
    exit;
});

$router->post('/api/restore', function() use ($db, $authRequired) {
    $authRequired(['admin']);
    $b = json_body();
    if (isset($b['products'])) {
        $db->pdo()->exec('DELETE FROM products');
        $ins = $db->pdo()->prepare('INSERT INTO products(id, sku, name, category, price, stock, cost) VALUES (:id,:s,:n,:c,:p,:st,:co)');
        foreach ($b['products'] as $p) {
            $ins->execute([':id'=>$p['id'], ':s'=>$p['sku'], ':n'=>$p['name'], ':c'=>$p['category'], ':p'=>$p['price'], ':st'=>$p['stock'], ':co'=>$p['cost'] ?? ($p['price']*0.8)]);
        }
    }
    if (isset($b['invoices'])) {
        $db->pdo()->exec('DELETE FROM invoices');
        $db->pdo()->exec('DELETE FROM invoice_items');
        $ins = $db->pdo()->prepare('INSERT INTO invoices(invoice_no,date,customer,subtotal,discount,tax,amount,status,created_by) VALUES (:no,:d,:c,0,0,0,:a,:s,:cb)');
        foreach ($b['invoices'] as $inv) {
            $ins->execute([':no'=>$inv['id'], ':d'=>$inv['date'], ':c'=>$inv['customer'] ?? '', ':a'=>$inv['amount'], ':s'=>$inv['status'] ?? 'Paid', ':cb'=>'system']);
        }
    }
    if (isset($b['users'])) {
        // keep current admin password
        $adminPwd = $db->pdo()->query("SELECT password FROM users WHERE role = 'admin' LIMIT 1")->fetchColumn();
        $db->pdo()->exec('DELETE FROM users');
        $ins = $db->pdo()->prepare('INSERT INTO users(id, username, password, full_name, role, status) VALUES (:id,:u,:p,:f,:r,:s)');
        foreach ($b['users'] as $u) {
            $pwd = ($u['role'] === 'admin' && $adminPwd) ? $adminPwd : password_hash('password', PASSWORD_BCRYPT);
            $ins->execute([':id'=>$u['id'], ':u'=>$u['username'], ':p'=>$pwd, ':f'=>$u['fullName'] ?? '', ':r'=>$u['role'] ?? 'cashier', ':s'=>$u['status'] ?? 'active']);
        }
    }
    json_response(['message'=>'Data restored successfully']);
});

// Fallback for SPA route: serve index.html
$router->fallback(function() use ($publicPath) {
    $index = $publicPath . '/index.html';
    if (is_file($index)) {
        header('Content-Type: text/html; charset=utf-8');
        readfile($index);
        return;
    }
    json_response(['message'=>'Route not found'], 404);
});

// Dispatch
$router->dispatch($_SERVER['REQUEST_METHOD'] ?? 'GET', $requestUri);


