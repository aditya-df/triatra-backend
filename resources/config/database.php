<?php 
    class Database {
        
		private $host = "4.193.181.36";
        private $port = "5432";
        private $database_name = "iris";
        private $username = "postgres";
        private $password = "Passw0rd";

        public $conn;

        public function getConnectionPostgreSQL(){
            $this->conn = null;
            try{
                $this->conn = new PDO("pgsql:host=" . $this->host . ";port=" . $this->port . ";dbname=" . $this->database_name, $this->username, $this->password);
                // $this->conn->exec("set names utf8");
            }catch(PDOException $exception){
                echo "Database could not be connected: " . $exception->getMessage();
            }
            return $this->conn;
        }	
    }  
?>