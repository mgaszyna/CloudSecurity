<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require 'vendor/autoload.php';


use Aws\SecretsManager\SecretsManagerClient;
use Aws\Exception\AwsException;

$client = new Aws\SecretsManager\SecretsManagerClient([
    'version' => '2017-10-17',
    'region' => 'us-east-1',
]);

$secret_name = 'projekt-db-secret';

try {
    $result = $client->getSecretValue([
        'SecretId' => $secret_name,
    ]);
} catch (AwsException $e) {
    throw $e;
}

$secret = $result['SecretString'];
#echo $secret;
$secretv = json_decode($secret,true);

try {
        $dbhost = $secretv['host'];
        $dbname=$secretv['dbInstanceIdentifier'];
        $dbuser = $secretv['username'];
        $dbpass = $secretv['password'];
        $connect = new PDO(
"mysql:host=$dbhost;dbname=$dbname", $dbuser, $dbpass);
    }
   catch (PDOException $e) {
        echo "Error : " . $e->getMessage() . "<br/>";
        die();
    }
    $q = $connect->query("SELECT fruit_name, color FROM fruits;");
    $qresults = $q->fetchAll(\PDO::FETCH_ASSOC);
    foreach ($qresults as $r) {
            //foreach ($r as $key => $value){echo "$key => $value \n";}
            if(isset($_POST['fruit'])){
                if($_POST['fruit'] == $r['fruit_name']){
                        $background = $r['color'];
                }
            }
    }


?><!doctype html>
<html lang="en">
  <head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>Favorite Fruit</title>
    <!-- Bootstrap 5 -->
    <link
      href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
      rel="stylesheet"
    />
<?php if(isset($background)){echo "<style>body {background-color: $background !important;} </style>";}?>
  </head>

  <body>
    <div class="position-absolute top-0 start-0 m-2 px-2 py-1 bg-white border rounded small fw-semibold">
      Server A
    </div>
    <div class="container py-5">
      <div class="row justify-content-center">
        <div class="col-12 col-md-8 col-lg-6">
          <div class="card shadow-sm">
            <div class="card-body p-4 bg-primary-subtle">
              <h1 class="h4 mb-3">What’s your favorite fruit?</h1>

              <form  method="post">
<?php foreach ($qresults as $qres):
                  $fruit = $qres['fruit_name'];
                  $id = $fruit;
                  $label = ucfirst($fruit);
                ?>
                <div class="form-check mb-2">
                        <input class="form-check-input" type="radio" name="fruit" id="<?php echo htmlspecialchars($id, ENT_QUOTES, 'UTF-8')?>;" value="<?php echo htmlspecialchars($id, ENT_QUOTES, 'UTF-8'); ?>">
                  <label class="form-check-label" for=<?php echo htmlspecialchars($id, ENT_QUOTES, 'UTF-8'); ?>><?php echo htmlspecialchars($label, ENT_QUOTES, 'UTF-8'); ?></label>
                </div>
                <?php endforeach; ?>
                <button type="submit" class="btn btn-primary">Submit</button>
              </form>

            </div>
          </div>
        </div>
      </div>
    </div>
  </body>
</html>

