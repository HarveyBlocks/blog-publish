<?php

namespace app\http;

use RuntimeException;

class ServerException extends RuntimeException {
    public int $http_response_code;

    public function __construct(int|HttpResponseCode $http_response_code, ?string $message = null) {
        $code_type = gettype($http_response_code);
        $this->http_response_code = $code_type === "integer" ? $http_response_code : $http_response_code->value;
        if ($message === null && $code_type === "integer") {
            parent::__construct('' . $http_response_code);
        } else if ($message === null) {
            parent::__construct($http_response_code->name);
        } else {
            parent::__construct($message);

        }

    }
}

