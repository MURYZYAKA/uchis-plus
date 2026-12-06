<?php

require_once __DIR__ . "/helpers/response.php";

Response::success(
    "API образовательной платформы Учись+ работает",
    [
        "version" => "1.0",
        "status" => "online"
    ]
);