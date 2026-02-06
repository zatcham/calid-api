<?php

declare(strict_types=1);

namespace App\Alerts\Service;

use App\Alerts\Exception\InvalidDslExpressionException;

class AlertDslEvaluator
{
    /**
     * Evaluate a simple DSL expression against provided context values.
     * Supports AND/OR, comparisons, and FOR duration with rolling window check (handled by caller).
     *
     * @param string $expression
     * @param array<string, float|int> $context
     */
    public function evaluate(string $expression, array $context): bool
    {
        $tokens = $this->tokenize($expression);
        $rpn = $this->toRpn($tokens);
        return $this->evaluateRpn($rpn, $context);
    }

    private function tokenize(string $expression): array
    {
        $pattern = '/\\s*(>=|<=|==|!=|>|<|AND|OR|\\(|\\)|[A-Za-z_][A-Za-z0-9_]*|[0-9]+(?:\\.[0-9]+)?)\\s*/i';
        if (!preg_match_all($pattern, $expression, $matches)) {
            throw new InvalidDslExpressionException('Unable to parse expression');
        }
        return $matches[1];
    }

    private function toRpn(array $tokens): array
    {
        $output = [];
        $stack = [];
        $precedence = ['OR' => 1, 'AND' => 2, '>' => 3, '>=' => 3, '<' => 3, '<=' => 3, '==' => 3, '!=' => 3];
        $operators = ['AND', 'OR', '>', '>=', '<', '<=', '==', '!='];

        foreach ($tokens as $token) {
            $upper = strtoupper($token);
            if ($token === '(') {
                $stack[] = $token;
            } elseif ($token === ')') {
                while (!empty($stack) && end($stack) !== '(') {
                    $output[] = array_pop($stack);
                }
                if (empty($stack)) {
                    throw new InvalidDslExpressionException('Mismatched parentheses');
                }
                array_pop($stack); // remove '('
            } elseif (in_array($upper, $operators, true)) {
                // Operators (check this BEFORE identifier pattern since AND/OR match identifier regex)
                while (!empty($stack) && end($stack) !== '(' && $precedence[strtoupper(end($stack))] >= $precedence[$upper]) {
                    $output[] = array_pop($stack);
                }
                $stack[] = $upper;
            } elseif (is_numeric($token)) {
                $output[] = $token;
            } elseif (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $token)) {
                // Identifiers (variables)
                $output[] = $token;
            }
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
        $operators = ['>', '>=', '<', '<=', '==', '!=', 'AND', 'OR'];

        foreach ($tokens as $token) {
            $upper = strtoupper($token);
            // Check operators first (AND/OR match identifier regex too)
            if (in_array($upper, $operators, true)) {
                if (count($stack) < 2) {
                    throw new InvalidDslExpressionException('Insufficient operands');
                }
                $b = array_pop($stack);
                $a = array_pop($stack);
                $result = match ($upper) {
                    '>' => $a > $b,
                    '>=' => $a >= $b,
                    '<' => $a < $b,
                    '<=' => $a <= $b,
                    '==' => $a == $b,
                    '!=' => $a != $b,
                    'AND' => (bool)$a && (bool)$b,
                    'OR' => (bool)$a || (bool)$b,
                };
                $stack[] = $result ? 1 : 0;
            } elseif (is_numeric($token)) {
                $stack[] = (float) $token;
            } elseif (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $token)) {
                if (!array_key_exists($token, $context)) {
                    throw new InvalidDslExpressionException(sprintf('Unknown identifier %s', $token));
                }
                $stack[] = $context[$token];
            }
        }

        if (count($stack) !== 1) {
            throw new InvalidDslExpressionException('Invalid expression');
        }

        return (bool) array_pop($stack);
    }
}
