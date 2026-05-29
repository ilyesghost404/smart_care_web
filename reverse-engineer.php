<?php
require_once 'vendor/autoload.php';

$dbHost = 'localhost';
$dbName = 'smartcare_db';
$dbUser = 'postgres';
$dbPass = '0000';
$dbPort = 5432;

$namespace = 'App\\Entity';
$outputDir = __DIR__ . '/src/Entity';

if (!is_dir($outputDir)) {
    mkdir($outputDir, 0777, true);
}

try {
    $pdo = new PDO("pgsql:host=$dbHost;port=$dbPort;dbname=$dbName", $dbUser, $dbPass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    echo "Connected successfully\n";
} catch (PDOException $e) {
    die("Connection failed: ".$e->getMessage());
}

# récupérer les tables
$stmt = $pdo->query("
    SELECT tablename
    FROM pg_tables
    WHERE schemaname='public'
");

$tables = $stmt->fetchAll(PDO::FETCH_COLUMN);

foreach ($tables as $table) {

    echo "Generating entity for $table\n";

    $className = ucfirst($table);

    # récupérer les colonnes
    $stmt = $pdo->prepare("
        SELECT column_name,data_type,is_nullable
        FROM information_schema.columns
        WHERE table_name = :table
    ");

    $stmt->execute(['table'=>$table]);
    $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $entity = "<?php\n\n";
    $entity .= "namespace $namespace;\n\n";
    $entity .= "use Doctrine\\ORM\\Mapping as ORM;\n\n";

    $entity .= "#[ORM\\Entity]\n";
    $entity .= "#[ORM\\Table(name: '$table')]\n";

    $entity .= "class $className\n{\n";

    foreach ($columns as $column){

        $name = $column['column_name'];
        $type = mapType($column['data_type']);
        $nullable = $column['is_nullable']=='YES'?'true':'false';

        if($name=="id"){

            $entity .= "    #[ORM\\Id]\n";
            $entity .= "    #[ORM\\GeneratedValue]\n";
            $entity .= "    #[ORM\\Column]\n";
            $entity .= "    private ?int \$$name = null;\n\n";

        }else{

            $entity .= "    #[ORM\\Column(nullable:$nullable)]\n";
            $entity .= "    private ?$type \$$name = null;\n\n";

        }

    }

    $entity .= "}\n";

    file_put_contents("$outputDir/$className.php",$entity);
}

echo "Entities generated successfully!\n";

function mapType($type){

    switch($type){

        case 'integer':
        case 'bigint':
            return 'int';

        case 'numeric':
        case 'double precision':
        case 'real':
            return 'float';

        case 'boolean':
            return 'bool';

        case 'date':
        case 'timestamp without time zone':
        case 'timestamp with time zone':
            return '\\DateTimeInterface';

        default:
            return 'string';
    }
}
