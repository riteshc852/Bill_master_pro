<?php
declare(strict_types=1);

namespace Core;

use PDO;
use PDOException;

class Database {
    private string $path;
    private PDO $pdo;

    public function __construct(string $sqlitePath) {
        $this->path = $sqlitePath;
        $this->pdo = $this->connect($sqlitePath);
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    }

    public function pdo(): PDO { return $this->pdo; }

    private function connect(string $path): PDO {
        $dir = dirname($path);
        if (!is_dir($dir)) mkdir($dir, 0777, true);
        return new PDO('sqlite:' . $path);
    }

    public function migrate(): void {
        // users
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            username TEXT UNIQUE NOT NULL,
            password TEXT NOT NULL,
            full_name TEXT NOT NULL,
            role TEXT NOT NULL,
            status TEXT NOT NULL
        )');

        // products
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS products (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            sku TEXT UNIQUE NOT NULL,
            name TEXT NOT NULL,
            category TEXT NOT NULL,
            price REAL NOT NULL,
            stock INTEGER NOT NULL,
            cost REAL NOT NULL
        )');

        // invoices
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS invoices (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            invoice_no TEXT UNIQUE NOT NULL,
            date TEXT NOT NULL,
            customer TEXT NOT NULL,
            subtotal REAL NOT NULL,
            discount REAL NOT NULL,
            tax REAL NOT NULL,
            amount REAL NOT NULL,
            status TEXT NOT NULL,
            created_by TEXT NOT NULL
        )');

        // invoice items
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS invoice_items (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            invoice_id INTEGER NOT NULL,
            product_id INTEGER NOT NULL,
            name TEXT NOT NULL,
            price REAL NOT NULL,
            quantity INTEGER NOT NULL,
            FOREIGN KEY(invoice_id) REFERENCES invoices(id) ON DELETE CASCADE,
            FOREIGN KEY(product_id) REFERENCES products(id)
        )');

        $this->seedIfEmpty();
    }

    private function seedIfEmpty(): void {
        $hasUsers = (int)$this->pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0;
        if (!$hasUsers) {
            $ins = $this->pdo->prepare('INSERT INTO users(username,password,full_name,role,status) VALUES (:u,:p,:f,:r,:s)');
            $commonHash = password_hash('admin123', PASSWORD_BCRYPT);
            $ins->execute([':u'=>'admin',':p'=>$commonHash,':f'=>'Admin User',':r'=>'admin',':s'=>'active']);
            $ins->execute([':u'=>'manager',':p'=>$commonHash,':f'=>'Manager User',':r'=>'manager',':s'=>'active']);
            $ins->execute([':u'=>'cashier',':p'=>$commonHash,':f'=>'Cashier User',':r'=>'cashier',':s'=>'active']);
        }

        $hasProducts = (int)$this->pdo->query('SELECT COUNT(*) FROM products')->fetchColumn() > 0;
        if (!$hasProducts) {
            $products = [
                ['LAP001','Dell Laptop','Electronics',45000,25,40000],
                ['MOB001','iPhone 13','Electronics',65000,15,60000],
                ['SHI001','Cotton Shirt','Clothing',1200,50,800],
                ['BOO001','JavaScript Guide','Books',599,30,400],
                ['CAM001','Canon DSLR','Electronics',35000,8,32000],
            ];
            $ins = $this->pdo->prepare('INSERT INTO products(sku,name,category,price,stock,cost) VALUES (?,?,?,?,?,?)');
            foreach ($products as $p) { $ins->execute($p); }
        }

        $hasInvoices = (int)$this->pdo->query('SELECT COUNT(*) FROM invoices')->fetchColumn() > 0;
        if (!$hasInvoices) {
            $invoices = [
                ['INV001','2025-01-15','John Doe',0,0,0,46200,'Paid','admin'],
                ['INV002','2025-01-15','Jane Smith',0,0,0,1998,'Pending','admin'],
                ['INV003','2025-01-14','Mike Johnson',0,0,0,65599,'Paid','admin'],
            ];
            $ins = $this->pdo->prepare('INSERT INTO invoices(invoice_no,date,customer,subtotal,discount,tax,amount,status,created_by) VALUES (?,?,?,?,?,?,?,?,?)');
            foreach ($invoices as $inv) { $ins->execute($inv); }
        }
    }
}



