<?php
/**
 * @throws Exception
 */
function assertTrue($condition, $message = 'Assertion failed'): void {
    if (!$condition) {
        throw new Exception($message);
    }
    // PASS
}

/**
 * @throws Exception
 */
function assertSame($expected, $actual, $message = 'Assertion failed'): void {
    if ($expected !== $actual) {
        throw new Exception("$message. Expected: " . var_export($expected, true) . ", Actual: " . var_export($actual, true));
    }
    // PASS
}

/**
 * @throws Exception
 */
function expectException($callback, $exceptionClass, $message = 'Expected exception not thrown'): void {
    try {
        $callback();
    } catch (Exception $e) {
        // Allow subclasses
        if (!($e instanceof $exceptionClass)) {
            throw new Exception("Expected $exceptionClass, got " . get_class($e));
        }
        // PASS
        return;
    }
    throw new Exception($message);
}
