<?php

// Yeh file database connections ki setting rakhti hai.
// Laptop par SQLite, university server par PostgreSQL; default DB_CONNECTION se badalta hai.
use Illuminate\Support\Str;
use Pdo\Mysql;

return [

    /*
    |--------------------------------------------------------------------------
    | Default Database Connection Name — kaunsa connection default hai
    |--------------------------------------------------------------------------
    |
    | Neeche wale connections mein se kaunsa default istemal ho — jab koi
    | query mein connection ka naam na likha ho to yahi chalta hai.
    | CUSTOM: default 'sqlite' hai (laptop par SQLite file); server par
    | .env mein DB_CONNECTION=pgsql karna hai.
    |
    */

    'default' => env('DB_CONNECTION', 'sqlite'),

    /*
    |--------------------------------------------------------------------------
    | Database Connections — saare connections
    |--------------------------------------------------------------------------
    |
    | Har database system ka connection yahan hai. Is app mein sirf do
    | istemal hote hain: sqlite (laptop) aur pgsql (university server).
    | Baaki (mysql/mariadb/sqlsrv) sirf Laravel stock options hain.
    |
    */

    'connections' => [

        'sqlite' => [
            'driver' => 'sqlite',
            'url' => env('DB_URL'),
            'database' => env('DB_DATABASE', database_path('database.sqlite')),
            'prefix' => '',
            // CUSTOM (Master Report 10): DB_FOREIGN_KEYS env gate khatam kar diya —
            // foreign keys SQLite par HAMESHA ON hain. Pehle aik stray .env line
            // (DB_FOREIGN_KEYS=false) se saare FK chup-chap band ho jate the —
            // jin deletes ko RESTRICT ya cascade hona tha, woh ho jate the,
            // aur app kabhi warning nahi deti thi. Koi install nahi hai
            // jahan FK band karne ki zaroorat ho.
            'foreign_key_constraints' => true,
            // CUSTOM (Item 18): WAL + busy_timeout taake laptop par concurrent writes
            // "database is locked" na dein. busy_timeout 5 SECOND PER STATEMENT hai,
            // per page nahi — har statement writer ke peeche 5s tak ruk sakta hai,
            // aur aik page ~30 statements chalata hai, to contended SQLite file par
            // dashboard load phir bhi lambi atak sakta hai. (Round 5 note, Technical P1-2:
            // dashboard ~58s isi wajah se tha.) Sessions aur cache bhi isi SQLite file
            // par hain default (SESSION_DRIVER / CACHE_STORE), is liye har session/cache
            // write attendance reads se takrata hai; university server (PostgreSQL) par
            // yeh masla khatam ho jayega.
            // lockForUpdate() SQLite par NO-OP hai — laptop par asal protection
            // LeaveController ke in-transaction re-checks hain; row locks sirf
            // PostgreSQL par kaam karte hain. Laptop par aik hi `php artisan serve`
            // process rakho (DEPLOY.md §5).
            // Kyun WAL: WAL mode mein reads aur writes aik doosre ko kam rokte hain.
            'busy_timeout' => 5000,
            'journal_mode' => 'WAL',
            'synchronous' => 'NORMAL',
            'transaction_mode' => 'DEFERRED',
        ],

        'mysql' => [
            'driver' => 'mysql',
            'url' => env('DB_URL'),
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', '3306'),
            'database' => env('DB_DATABASE', 'laravel'),
            'username' => env('DB_USERNAME', 'root'),
            'password' => env('DB_PASSWORD', ''),
            'unix_socket' => env('DB_SOCKET', ''),
            'charset' => env('DB_CHARSET', 'utf8mb4'),
            'collation' => env('DB_COLLATION', 'utf8mb4_unicode_ci'),
            'prefix' => '',
            'prefix_indexes' => true,
            'strict' => true,
            'engine' => null,
            'options' => extension_loaded('pdo_mysql') ? array_filter([
                Mysql::ATTR_SSL_CA => env('MYSQL_ATTR_SSL_CA'),
            ]) : [],
        ],

        'mariadb' => [
            'driver' => 'mariadb',
            'url' => env('DB_URL'),
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', '3306'),
            'database' => env('DB_DATABASE', 'laravel'),
            'username' => env('DB_USERNAME', 'root'),
            'password' => env('DB_PASSWORD', ''),
            'unix_socket' => env('DB_SOCKET', ''),
            'charset' => env('DB_CHARSET', 'utf8mb4'),
            'collation' => env('DB_COLLATION', 'utf8mb4_unicode_ci'),
            'prefix' => '',
            'prefix_indexes' => true,
            'strict' => true,
            'engine' => null,
            'options' => extension_loaded('pdo_mysql') ? array_filter([
                Mysql::ATTR_SSL_CA => env('MYSQL_ATTR_SSL_CA'),
            ]) : [],
        ],

        // CUSTOM: university server ka connection — DB_CONNECTION=pgsql par yahi chalta hai (PostgreSQL 16).
        'pgsql' => [
            'driver' => 'pgsql',
            'url' => env('DB_URL'),
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', '5432'),
            'database' => env('DB_DATABASE', 'laravel'),
            'username' => env('DB_USERNAME', 'root'),
            'password' => env('DB_PASSWORD', ''),
            'charset' => env('DB_CHARSET', 'utf8'),
            'prefix' => '',
            'prefix_indexes' => true,
            'search_path' => 'public',
            'sslmode' => env('DB_SSLMODE', 'prefer'),
        ],

        'sqlsrv' => [
            'driver' => 'sqlsrv',
            'url' => env('DB_URL'),
            'host' => env('DB_HOST', 'localhost'),
            'port' => env('DB_PORT', '1433'),
            'database' => env('DB_DATABASE', 'laravel'),
            'username' => env('DB_USERNAME', 'root'),
            'password' => env('DB_PASSWORD', ''),
            'charset' => env('DB_CHARSET', 'utf8'),
            'prefix' => '',
            'prefix_indexes' => true,
            // 'encrypt' => env('DB_ENCRYPT', 'yes'),
            // 'trust_server_certificate' => env('DB_TRUST_SERVER_CERTIFICATE', 'false'),
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Migration Repository Table — migrations ka hisaab
    |--------------------------------------------------------------------------
    |
    | Yeh table rakhti hai ke kaunsi migrations chal chuki hain — is se pata
    | chalta hai ke disk par kaunsi migrations abhi database par nahi chali.
    | Table ka naam 'migrations' hai; update_date_on_publish se publish par date update hoti hai.
    |
    */

    'migrations' => [
        'table' => 'migrations',
        'update_date_on_publish' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Redis Databases — Redis ki setting
    |--------------------------------------------------------------------------
    |
    | Redis aik tez key-value store hai — Memcached se zyada commands deta hai.
    | Server plan mein Redis cache/queue ke liye hai; default cache/queue
    | abhi database par hain. Connection setting neeche hain.
    |
    */

    'redis' => [

        'client' => env('REDIS_CLIENT', 'phpredis'),

        'options' => [
            'cluster' => env('REDIS_CLUSTER', 'redis'),
            'prefix' => env('REDIS_PREFIX', Str::slug((string) env('APP_NAME', 'laravel')).'-database-'),
            'persistent' => env('REDIS_PERSISTENT', false),
        ],

        'default' => [
            'url' => env('REDIS_URL'),
            'host' => env('REDIS_HOST', '127.0.0.1'),
            'username' => env('REDIS_USERNAME'),
            'password' => env('REDIS_PASSWORD'),
            'port' => env('REDIS_PORT', '6379'),
            'database' => env('REDIS_DB', '0'),
            'max_retries' => env('REDIS_MAX_RETRIES', 3),
            'backoff_algorithm' => env('REDIS_BACKOFF_ALGORITHM', 'decorrelated_jitter'),
            'backoff_base' => env('REDIS_BACKOFF_BASE', 100),
            'backoff_cap' => env('REDIS_BACKOFF_CAP', 1000),
        ],

        'cache' => [
            'url' => env('REDIS_URL'),
            'host' => env('REDIS_HOST', '127.0.0.1'),
            'username' => env('REDIS_USERNAME'),
            'password' => env('REDIS_PASSWORD'),
            'port' => env('REDIS_PORT', '6379'),
            'database' => env('REDIS_CACHE_DB', '1'),
            'max_retries' => env('REDIS_MAX_RETRIES', 3),
            'backoff_algorithm' => env('REDIS_BACKOFF_ALGORITHM', 'decorrelated_jitter'),
            'backoff_base' => env('REDIS_BACKOFF_BASE', 100),
            'backoff_cap' => env('REDIS_BACKOFF_CAP', 1000),
        ],

    ],

];
