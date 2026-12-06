<?php

class Database
{
    private $host = "localhost";
    private $db_name = "education_platform";
    private $username = "root";
    private $password = "";

    public function connect()
    {
        $dsn = "mysql:host=" . $this->host
             . ";dbname=" . $this->db_name
             . ";charset=utf8mb4";

        $connection = new PDO(
            $dsn,
            $this->username,
            $this->password,
            [
                PDO::ATTR_ERRMODE =>
                    PDO::ERRMODE_EXCEPTION,

                PDO::ATTR_DEFAULT_FETCH_MODE =>
                    PDO::FETCH_ASSOC,

                PDO::ATTR_EMULATE_PREPARES =>
                    false
            ]
        );

        return $connection;
    }
}