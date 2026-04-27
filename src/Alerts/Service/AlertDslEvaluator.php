<?php
declare(strict_types=1);

namespace App\Alerts\Service;

use App\Alerts\Exception\InvalidDslExpressionException;

class AlertDslEvaluator
{
    private array $rpnCache = [];

    private const array PRECEDENCE = [
        'OR' => 1,
        'AND' => 2,
        'NOT' => 2,
        '>' => 3,
        '>=' => 3,
        '<' => 3,
        '<=' => 3,
        '==' => 3,
        '!=' => 3,
    ];

    /**
     * Evaluate a simple DSL expression against provided context values.
     * Supports AND/OR, comparisons, and FOR duration with rolling window check (handled by caller).
     *
     * @param string $expression
     * @param array<string, float|int> $context
     */
    public function evaluate(string $expression, array $context): bool
    {
        // Optimise
        if (!isset($this->rpnCache[$expression])) {
            $tokens = $this->tokenize($expression);
            $this->rpnCache[$expression] = $this->toRpn($tokens);
        }
        return $this->evaluateRpn($this->rpnCache[$expression], $context);
    }

    private function tokenize(string $expression): array
    {
        $pattern = '/\s*(>=|<=|==|!=|>|<|AND|NOT|OR|\(|\)|[A-Za-z_][A-Za-z0-9_]*|\d+(?:\.\d+)?)\s*/i';
        if (!preg_match_all($pattern, $expression, $matches)) {
            throw new InvalidDslExpressionException('Unable to parse expression');
        }
        return $matches[1];
    }

    /**
     * @param list<string> $tokens
     * @return list<string|float|int>
     */
    private function toRpn(array $tokens): array
    {
        $output = [];
        $stack = [];

        foreach ($tokens as $token) {
            // Handle nums early
            if (is_numeric($token)) {
                // Cast to int or float so evaluateRpn knows it's a number, not a variable name
                $output[] = str_contains($token, '.') ? (float)$token : (int)$token;
                continue;
            }

            // Handle pars
            if ($token === '(') {
                $stack[] = $token;
                continue;
            } elseif ($token === ')') {
                while (($top = end($stack)) !== false && $top !== '(') { // Unwind to output
                    $output[] = array_pop($stack);
                }
                if (empty($stack)) {
                    throw new InvalidDslExpressionException('Mismatched parentheses');
                }
                array_pop($stack); // remove '('
                continue;
            }

            $upper = strtoupper($token);
            // Check operators first (AND/OR match identifier regex too) - O(1)
            if (isset(self::PRECEDENCE[$upper])) {
                while (!empty($stack) && end($stack) !== '(' &&
                    ($top = end($stack)) !== '(' && self::PRECEDENCE[$top] >= self::PRECEDENCE[$upper])
                {
                    $output[] = array_pop($stack);
                }
                $stack[] = $upper;
                continue;
            }

            // Identifiers (variables) by power of deduction
            // Tokeniser stops us from getting bad data here
            $output[] = $token;
        }

        while (!empty($stack)) {
            $op = array_pop($stack);
            if ($op === '(' || $op === ')') {
                throw new InvalidDslExpressionException('Mismatched parentheses');
            }
            $output[] = $op;
        }

        return $output;
    }

    private function evaluateRpn(array $tokens, array $context): bool
    {
        $stack = [];

        foreach ($tokens as $token) {
            // echo $token . '<br>';
            // Numbers
            if (is_int($token) || is_float($token)) {
                $stack[] = $token;
                continue;
            }
            // Operators
            if (is_string($token) && isset(self::PRECEDENCE[$token])) {
                if (count($stack) < 2) {
                    throw new InvalidDslExpressionException('Insufficient operands');
                }
                $b = array_pop($stack);
                $a = array_pop($stack);

                $stack[] = match ($token) {
                    '>' => $a > $b,
                    '>=' => $a >= $b,
                    '<' => $a < $b,
                    '<=' => $a <= $b,
                    '==' => $a == $b,
                    '!=' => $a != $b,
                    // Boolean casting for logical ops?
                    'AND' => (bool)$a && (bool)$b,
                    'OR' => (bool)$a || (bool)$b,
                    'NOT' => (bool)$a !== (bool)$b,
                    default => throw new InvalidDslExpressionException("Unknown operator: $token"),
                };
                print_r($stack);

                continue;
            }

            // It's an operand (Variable or Literal) or number
            if (is_string($token)) {
                if (!isset($context[$token])) {
                    throw new InvalidDslExpressionException(sprintf('Unknown identifier "%s"', $token));
                }
                $stack[] = $context[$token];
            }
        }

        if (count($stack) !== 1) {
            throw new InvalidDslExpressionException('Invalid expression');
        }

        return (bool)$stack[0];
    }
}

//try {
//    echo "<br>";
//    $evaluator = new AlertDslEvaluator();
//
//    // Test Data
//    $expression = "a == 1 NOT (b == 1 AND c == 1)";
//    $context = ['a' => 1, 'b' => 0, 'c' => 1];
//
//    // Execution
//    $result = $evaluator->evaluate($expression, $context);
//
//    // Output
//    echo "Expression: " . $expression . "\n";
//    echo "Context:    " . json_encode($context) . "\n";
//    echo "Result:     " . ($result ? 'TRUE' : 'FALSE') . "\n";
//
//} catch (Exception $e) {
//    echo "Error: " . $e->getMessage() . "\n";
//}
