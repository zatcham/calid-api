<?php

declare(strict_types=1);

namespace App\Tests\Unit\Alerts;

use App\Alerts\Exception\InvalidDslExpressionException;
use App\Alerts\Service\AlertDslEvaluator;
use PHPUnit\Framework\TestCase;

class AlertDslEvaluatorTest extends TestCase
{
    private AlertDslEvaluator $evaluator;

    protected function setUp(): void
    {
        $this->evaluator = new AlertDslEvaluator();
    }

    public function testSimpleGreaterThan(): void
    {
        $result = $this->evaluator->evaluate('temperature > 25', ['temperature' => 30]);
        $this->assertTrue($result);

        $result = $this->evaluator->evaluate('temperature > 25', ['temperature' => 20]);
        $this->assertFalse($result);
    }

    public function testSimpleLessThan(): void
    {
        $result = $this->evaluator->evaluate('humidity < 50', ['humidity' => 40]);
        $this->assertTrue($result);

        $result = $this->evaluator->evaluate('humidity < 50', ['humidity' => 60]);
        $this->assertFalse($result);
    }

    public function testGreaterThanOrEqual(): void
    {
        $result = $this->evaluator->evaluate('temperature >= 25', ['temperature' => 25]);
        $this->assertTrue($result);

        $result = $this->evaluator->evaluate('temperature >= 25', ['temperature' => 30]);
        $this->assertTrue($result);

        $result = $this->evaluator->evaluate('temperature >= 25', ['temperature' => 20]);
        $this->assertFalse($result);
    }

    public function testLessThanOrEqual(): void
    {
        $result = $this->evaluator->evaluate('temperature <= 25', ['temperature' => 25]);
        $this->assertTrue($result);

        $result = $this->evaluator->evaluate('temperature <= 25', ['temperature' => 20]);
        $this->assertTrue($result);

        $result = $this->evaluator->evaluate('temperature <= 25', ['temperature' => 30]);
        $this->assertFalse($result);
    }

    public function testEquals(): void
    {
        $result = $this->evaluator->evaluate('status == 1', ['status' => 1]);
        $this->assertTrue($result);

        $result = $this->evaluator->evaluate('status == 1', ['status' => 0]);
        $this->assertFalse($result);
    }

    public function testNotEquals(): void
    {
        $result = $this->evaluator->evaluate('status != 0', ['status' => 1]);
        $this->assertTrue($result);

        $result = $this->evaluator->evaluate('status != 0', ['status' => 0]);
        $this->assertFalse($result);
    }

    public function testAndExpression(): void
    {
        // Both conditions true
        $result = $this->evaluator->evaluate(
            'temp > 30 AND humidity > 70',
            ['temp' => 35, 'humidity' => 80]
        );
        $this->assertTrue($result);

        // First condition false
        $result = $this->evaluator->evaluate(
            'temp > 30 AND humidity > 70',
            ['temp' => 25, 'humidity' => 80]
        );
        $this->assertFalse($result);

        // Second condition false
        $result = $this->evaluator->evaluate(
            'temp > 30 AND humidity > 70',
            ['temp' => 35, 'humidity' => 60]
        );
        $this->assertFalse($result);

        // Both conditions false
        $result = $this->evaluator->evaluate(
            'temp > 30 AND humidity > 70',
            ['temp' => 25, 'humidity' => 60]
        );
        $this->assertFalse($result);
    }

    public function testOrExpression(): void
    {
        // Either condition triggers alert
        $result = $this->evaluator->evaluate(
            'temp > 35 OR temp < 5',
            ['temp' => 40]
        );
        $this->assertTrue($result);

        $result = $this->evaluator->evaluate(
            'temp > 35 OR temp < 5',
            ['temp' => 2]
        );
        $this->assertTrue($result);

        // Neither condition met
        $result = $this->evaluator->evaluate(
            'temp > 35 OR temp < 5',
            ['temp' => 20]
        );
        $this->assertFalse($result);
    }

    public function testNestedParentheses(): void
    {
        // (a > 1 AND b < 2) OR c == 3
        // When first group is true
        $result = $this->evaluator->evaluate(
            '(a > 1 AND b < 2) OR c == 3',
            ['a' => 5, 'b' => 1, 'c' => 0]
        );
        $this->assertTrue($result);

        // When second condition is true
        $result = $this->evaluator->evaluate(
            '(a > 1 AND b < 2) OR c == 3',
            ['a' => 0, 'b' => 5, 'c' => 3]
        );
        $this->assertTrue($result);

        // When neither is true
        $result = $this->evaluator->evaluate(
            '(a > 1 AND b < 2) OR c == 3',
            ['a' => 0, 'b' => 5, 'c' => 0]
        );
        $this->assertFalse($result);
    }

    public function testComplexNestedExpression(): void
    {
        // ((temp > 30 AND humidity > 80) OR pressure < 900)
        $result = $this->evaluator->evaluate(
            '((temp > 30 AND humidity > 80) OR pressure < 900)',
            ['temp' => 35, 'humidity' => 85, 'pressure' => 1000]
        );
        $this->assertTrue($result);

        $result = $this->evaluator->evaluate(
            '((temp > 30 AND humidity > 80) OR pressure < 900)',
            ['temp' => 25, 'humidity' => 75, 'pressure' => 850]
        );
        $this->assertTrue($result);
    }

    public function testAllOperators(): void
    {
        $testCases = [
            ['expression' => 'a > 5', 'context' => ['a' => 10], 'expected' => true],
            ['expression' => 'a >= 5', 'context' => ['a' => 5], 'expected' => true],
            ['expression' => 'a < 5', 'context' => ['a' => 3], 'expected' => true],
            ['expression' => 'a <= 5', 'context' => ['a' => 5], 'expected' => true],
            ['expression' => 'a == 5', 'context' => ['a' => 5], 'expected' => true],
            ['expression' => 'a != 5', 'context' => ['a' => 3], 'expected' => true],
        ];

        foreach ($testCases as $testCase) {
            $result = $this->evaluator->evaluate($testCase['expression'], $testCase['context']);
            $this->assertSame(
                $testCase['expected'],
                $result,
                sprintf('Failed for expression: %s', $testCase['expression'])
            );
        }
    }

    public function testFloatComparisons(): void
    {
        $result = $this->evaluator->evaluate('temperature > 25.5', ['temperature' => 26.0]);
        $this->assertTrue($result);

        $result = $this->evaluator->evaluate('temperature <= 25.5', ['temperature' => 25.5]);
        $this->assertTrue($result);
    }

    public function testCaseInsensitiveOperators(): void
    {
        // AND/OR should work in any case
        $result = $this->evaluator->evaluate('a > 1 and b > 1', ['a' => 5, 'b' => 5]);
        $this->assertTrue($result);

        $result = $this->evaluator->evaluate('a > 10 or b > 10', ['a' => 5, 'b' => 15]);
        $this->assertTrue($result);
    }

    public function testInvalidExpressionThrows(): void
    {
        $this->expectException(InvalidDslExpressionException::class);
        $this->evaluator->evaluate('temp >>> 30', ['temp' => 25]);
    }

    public function testMismatchedParenthesesThrows(): void
    {
        $this->expectException(InvalidDslExpressionException::class);
        $this->evaluator->evaluate('(a > 1 AND b < 2', ['a' => 5, 'b' => 1]);
    }

    public function testMismatchedClosingParenthesesThrows(): void
    {
        $this->expectException(InvalidDslExpressionException::class);
        $this->evaluator->evaluate('a > 1) AND b < 2', ['a' => 5, 'b' => 1]);
    }

    public function testMissingVariableThrows(): void
    {
        $this->expectException(InvalidDslExpressionException::class);
        $this->expectExceptionMessage('Unknown identifier temp');
        $this->evaluator->evaluate('temp > 25', ['humidity' => 30]);
    }

    public function testInsufficientOperandsThrows(): void
    {
        $this->expectException(InvalidDslExpressionException::class);
        $this->evaluator->evaluate('> 25', ['temp' => 30]);
    }

    public function testMultipleAndConditions(): void
    {
        $result = $this->evaluator->evaluate(
            'a > 1 AND b > 1 AND c > 1',
            ['a' => 5, 'b' => 5, 'c' => 5]
        );
        $this->assertTrue($result);

        $result = $this->evaluator->evaluate(
            'a > 1 AND b > 1 AND c > 1',
            ['a' => 5, 'b' => 5, 'c' => 0]
        );
        $this->assertFalse($result);
    }

    public function testMixedAndOrPrecedence(): void
    {
        // AND has higher precedence than OR
        // a > 1 OR b > 1 AND c > 1 should be parsed as: a > 1 OR (b > 1 AND c > 1)
        $result = $this->evaluator->evaluate(
            'a > 1 OR b > 1 AND c > 1',
            ['a' => 5, 'b' => 0, 'c' => 0]
        );
        $this->assertTrue($result); // a > 1 is true

        $result = $this->evaluator->evaluate(
            'a > 1 OR b > 1 AND c > 1',
            ['a' => 0, 'b' => 5, 'c' => 5]
        );
        $this->assertTrue($result); // b > 1 AND c > 1 is true

        $result = $this->evaluator->evaluate(
            'a > 1 OR b > 1 AND c > 1',
            ['a' => 0, 'b' => 5, 'c' => 0]
        );
        $this->assertFalse($result); // Neither is true
    }

    public function testUnderscoreInVariableNames(): void
    {
        $result = $this->evaluator->evaluate(
            'sensor_value > 100',
            ['sensor_value' => 150]
        );
        $this->assertTrue($result);

        $result = $this->evaluator->evaluate(
            'data_point_1 > 50 AND data_point_2 < 100',
            ['data_point_1' => 60, 'data_point_2' => 80]
        );
        $this->assertTrue($result);
    }
}
