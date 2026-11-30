<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\LlmSystemOne\Test\Unit\Model;

use Hryvinskyi\Llm\Api\Data\DecisionResultInterface;
use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Api\Data\QuestionInterface;
use Hryvinskyi\Llm\Api\Data\Verdict;
use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;
use Hryvinskyi\Llm\Api\Protocol\HttpMethod;
use Hryvinskyi\Llm\Api\Protocol\TransportFailure;
use Hryvinskyi\LlmSystemOne\Test\Unit\Fake\RecordingTransport;
use Hryvinskyi\LlmSystemOne\Test\Unit\SystemOneFixture;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The adapter against a recording transport: what it sends, how it splits, and how every exchange ends a decision
 */
class SystemOneProtocolTest extends TestCase
{
    use SystemOneFixture;

    public function testTheRequestCarriesBothKindsOfQuestionAndTheCredentialOnlyInItsHeader(): void
    {
        $transport = new RecordingTransport($this->delivered(200, self::json([
            'answers' => [
                'is_complaint' => ['type' => 'noul', 'noul' => 0.92],
                'wants' => ['type' => 'choice', 'choice' => 'refund', 'confidence' => 0.8,
                    'probabilities' => ['refund' => 0.8, 'repair' => 0.2]],
            ],
            'usage' => ['input_tokens' => 136, 'output_tokens' => 18],
            'model' => 'jev-1.14.0',
        ])));

        $result = $this->protocol($transport)->decide(
            $this->connection(),
            $this->request([$this->yesNo('is_complaint'), $this->choice('wants')]),
            $this->thresholds()
        );

        self::assertCount(1, $transport->sent);
        $sent = $transport->sent[0];
        self::assertSame(HttpMethod::Post, $sent->getMethod());
        self::assertSame('/v1/systemone', $sent->getPath());
        self::assertSame('https://jev-ai.pro/api', $sent->getConnection()->getEndpoint());
        self::assertSame([
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
            'Authorization' => 'Bearer ' . self::key(),
        ], $sent->getHeaders());
        self::assertSame(
            '{"state":"The parcel arrived late.","model":"jev-latest","questions":{'
            . '"is_complaint":{"type":"noul","instructions":"Is it a complaint?"},'
            . '"wants":{"type":"choice","instructions":"What does the customer want?",'
            . '"criteria":{"refund":"Asks for money back.","repair":"Asks for a repair."}}}}',
            $sent->getBody()
        );
        self::assertSame(Outcome::Answered, $result->getOutcome());
        self::assertSame('', $result->getReason());
        self::assertSame(0.92, $result->answer('is_complaint')?->probabilityOf('yes'));
        self::assertSame(['refund' => 0.8, 'repair' => 0.2], $result->answer('wants')?->getProbabilities());
        self::assertSame(136, $result->getUsage()->getInputTokens());
        self::assertSame(18, $result->getUsage()->getOutputTokens());
        self::assertSame(1, $result->getUsage()->getRequests());
        self::assertSame('jev', $result->getProvider());
        self::assertSame('jev-1.14.0', $result->getModel());
        self::assertFalse($result->isEstimated());
        $this->assertCredentialOnlyInTheHeader($transport, $result);
    }

    public function testASplitDecisionIsMergedInQuestionOrderWithItsUsageSummed(): void
    {
        $questions = $this->wideChoices(7);
        $transport = new RecordingTransport(
            $this->delivered(200, $this->choiceAnswers(array_slice($questions, 0, 3), 100, 10, 'jev-1.14.0')),
            $this->delivered(200, $this->choiceAnswers(array_slice($questions, 3, 3), 90, 9, 'jev-1.13.0'), 2),
            $this->delivered(200, $this->choiceAnswers(array_slice($questions, 6), 5, 1, 'jev-1.13.0'))
        );

        $result = $this->protocol($transport)->decide(
            $this->connection(),
            $this->request($questions),
            $this->thresholds()
        );

        self::assertCount(3, $transport->sent);
        self::assertSame(['c0', 'c1', 'c2'], $this->askedIds($transport->sent[0]->getBody()));
        self::assertSame(['c3', 'c4', 'c5'], $this->askedIds($transport->sent[1]->getBody()));
        self::assertSame(['c6'], $this->askedIds($transport->sent[2]->getBody()));
        self::assertSame(Outcome::Answered, $result->getOutcome());
        self::assertSame('', $result->getReason());
        self::assertSame(['c0', 'c1', 'c2', 'c3', 'c4', 'c5', 'c6'], array_keys($result->getAnswers()));
        foreach ($result->getAnswers() as $answer) {
            self::assertTrue($answer->isReadable());
        }
        self::assertSame(195, $result->getUsage()->getInputTokens());
        self::assertSame(20, $result->getUsage()->getOutputTokens());
        self::assertSame(4, $result->getUsage()->getRequests(), 'Every attempt of every part is a request.');
        self::assertSame('jev-1.14.0', $result->getModel(), 'The model is the one the first part named.');
        $this->assertCredentialOnlyInTheHeader($transport, $result);
    }

    public function testABodyOverTheSizeBoundIsSentInTwoRequests(): void
    {
        $questions = [$this->wideChoice('first'), $this->wideChoice('second'), $this->wideChoice('third')];
        $state = $this->stateMakingOneBodyOf(240000, $questions);
        $transport = new RecordingTransport(
            $this->delivered(200, '{"answers":{}}'),
            $this->delivered(200, '{"answers":{}}')
        );

        $this->protocol($transport)->decide(
            $this->connection(),
            $this->request($questions, $state),
            $this->thresholds()
        );

        self::assertCount(2, $transport->sent);
        self::assertSame(['first', 'second'], $this->askedIds($transport->sent[0]->getBody()));
        self::assertSame(['third'], $this->askedIds($transport->sent[1]->getBody()));
        foreach ($transport->sent as $request) {
            self::assertLessThan(240000, strlen($request->getBody()));
        }
    }

    public function testAStateOverItsBoundFailsAndNothingIsSent(): void
    {
        $transport = new RecordingTransport();

        $result = $this->protocol($transport)->decide(
            $this->connection(),
            $this->request([$this->yesNo('is_complaint')], str_repeat('a', 60003)),
            $this->thresholds()
        );

        self::assertSame(Outcome::Failed, $result->getOutcome());
        self::assertSame('state_too_large', $result->getReason());
        self::assertSame([], $transport->sent);
        self::assertSame(0, $result->getUsage()->getRequests());
        self::assertSame('jev', $result->getProvider());
        $this->assertCredentialOnlyInTheHeader($transport, $result);
    }

    public function testAQuestionThatCannotFitBesideTheStateFailsAndNothingIsSent(): void
    {
        $transport = new RecordingTransport();
        $criteria = [];
        for ($option = 0; $option < 32; $option++) {
            $criteria['o' . $option] = str_repeat("\u{1F600}", 2000);
        }

        $result = $this->protocol($transport)->decide(
            $this->connection(),
            $this->request([$this->yesNo('small'), $this->choice('huge', $criteria)]),
            $this->thresholds()
        );

        self::assertSame(Outcome::Failed, $result->getOutcome());
        self::assertSame('question_too_large', $result->getReason());
        self::assertSame([], $transport->sent);
        $this->assertCredentialOnlyInTheHeader($transport, $result);
    }

    #[DataProvider('everyExchange')]
    public function testEveryExchangeEndsTheDecisionWithItsOutcome(
        ?TransportFailure $failure,
        int $status,
        string $body,
        int $attempts,
        Outcome $expected,
        string $reason
    ): void {
        $transport = new RecordingTransport(
            $failure === null ? $this->delivered($status, $body, $attempts) : $this->failed($failure, $attempts)
        );

        $result = $this->protocol($transport)->decide(
            $this->connection(),
            $this->request([$this->yesNo('is_complaint')]),
            $this->thresholds()
        );

        self::assertSame($expected, $result->getOutcome());
        self::assertSame($reason, $result->getReason());
        self::assertSame([], $result->getAnswers());
        self::assertSame($attempts, $result->getUsage()->getRequests());
        self::assertSame('jev', $result->getProvider());
        self::assertSame('jev-latest', $result->getModel());
        $this->assertCredentialOnlyInTheHeader($transport, $result);
    }

    /**
     * @return array<string, array{0: ?TransportFailure, 1: int, 2: string, 3: int, 4: Outcome, 5: string}>
     */
    public static function everyExchange(): array
    {
        $echoingKey = '{"error":{"code":401,"message":"key ' . self::key() . ' is revoked"}}';

        return [
            'timeout' => [TransportFailure::Timeout, 0, '', 1, Outcome::TimedOut, 'timeout'],
            'connect' => [TransportFailure::Connect, 0, '', 2, Outcome::Failed, 'connect'],
            'refused address' => [TransportFailure::RefusedAddress, 0, '', 0, Outcome::Failed, 'refused_address'],
            'too large' => [TransportFailure::TooLarge, 0, '', 1, Outcome::Failed, 'too_large'],
            'protocol' => [TransportFailure::Protocol, 0, '', 1, Outcome::Failed, 'protocol'],
            'status 401' => [null, 401, $echoingKey, 1, Outcome::Failed, 'unauthorized'],
            'status 403' => [null, 403, '', 1, Outcome::Failed, 'unauthorized'],
            '429 after its retry' => [null, 429, '', 2, Outcome::Failed, 'rate_limited'],
            'status 402' => [null, 402, '', 1, Outcome::Failed, 'rejected'],
            'status 404' => [null, 404, '', 1, Outcome::Failed, 'rejected'],
            'status 422' => [null, 422, '{"error":{"code":422}}', 1, Outcome::Failed, 'rejected'],
            'status 500' => [null, 500, '', 1, Outcome::Failed, 'server_error'],
            '503 after its retry' => [null, 503, '', 2, Outcome::Failed, 'server_error'],
            'status 301' => [null, 301, '', 1, Outcome::Failed, 'server_error'],
            'status 204' => [null, 204, '', 1, Outcome::Failed, 'server_error'],
            '200, not JSON' => [
                null,
                200,
                '<html>' . self::key() . '</html>',
                1,
                Outcome::Malformed,
                'unreadable_body',
            ],
            '200, empty' => [null, 200, '', 1, Outcome::Malformed, 'unreadable_body'],
            '200, a list' => [null, 200, '[{"answers":{}}]', 1, Outcome::Malformed, 'unreadable_body'],
            '200, no answers' => [
                null,
                200,
                '{"usage":{"input_tokens":3,"output_tokens":1}}',
                1,
                Outcome::Malformed,
                'unreadable_body',
            ],
            '200, answers as a list' => [null, 200, '{"answers":[]}', 1, Outcome::Malformed, 'unreadable_body'],
            '200, answers as a string' => [null, 200, '{"answers":"yes"}', 1, Outcome::Malformed, 'unreadable_body'],
            '200, nested past the depth limit' => [
                null,
                200,
                '{"answers":{"is_complaint":' . str_repeat('[', 20) . str_repeat(']', 20) . '}}',
                1,
                Outcome::Malformed,
                'unreadable_body',
            ],
        ];
    }

    public function testAMalformedAnswerKeepsTheUsageItReported(): void
    {
        $transport = new RecordingTransport(
            $this->delivered(200, '{"usage":{"input_tokens":12,"output_tokens":3},"answers":null}')
        );

        $result = $this->protocol($transport)->decide(
            $this->connection(),
            $this->request([$this->yesNo('is_complaint')]),
            $this->thresholds()
        );

        self::assertSame(Outcome::Malformed, $result->getOutcome());
        self::assertSame('unreadable_body', $result->getReason());
        self::assertSame(12, $result->getUsage()->getInputTokens());
        self::assertSame(3, $result->getUsage()->getOutputTokens());
        self::assertSame(1, $result->getUsage()->getRequests());
    }

    public function testUnreadableAnswersStandBesideReadableOnes(): void
    {
        $offered = ['refund' => 'Asks for money back.', 'repair' => 'Asks for a repair.'];
        $transport = new RecordingTransport($this->delivered(200, self::json([
            'answers' => [
                'readable' => ['type' => 'noul', 'noul' => 0.1],
                'as_string' => ['type' => 'noul', 'noul' => '0.7'],
                'as_boolean' => ['type' => 'noul', 'noul' => true],
                'above_one' => ['type' => 'noul', 'noul' => 1.2],
                'below_zero' => ['type' => 'noul', 'noul' => -0.1],
                'not_an_object' => 0.5,
                'readable_choice' => ['type' => 'choice', 'probabilities' => ['refund' => 1, 'repair' => 0]],
                'unoffered' => ['type' => 'choice',
                    'probabilities' => ['refund' => 0.5, 'repair' => 0.3, 'exchange' => 0.2]],
                'short' => ['type' => 'choice', 'probabilities' => ['refund' => 0.9]],
                'choice_out_of_range' => ['type' => 'choice', 'probabilities' => ['refund' => 1.5, 'repair' => 0]],
                'choice_as_list' => ['type' => 'choice', 'probabilities' => [0.5, 0.5]],
                'not_asked' => ['type' => 'noul', 'noul' => 0.99],
            ],
            'usage' => ['input_tokens' => 40, 'output_tokens' => 9],
        ])));
        $questions = [
            $this->yesNo('readable'),
            $this->yesNo('missing'),
            $this->yesNo('as_string'),
            $this->yesNo('as_boolean'),
            $this->yesNo('above_one'),
            $this->yesNo('below_zero'),
            $this->yesNo('not_an_object'),
            $this->choice('readable_choice', $offered),
            $this->choice('unoffered', $offered),
            $this->choice('short', $offered),
            $this->choice('choice_out_of_range', $offered),
            $this->choice('choice_as_list', $offered),
        ];

        $result = $this->protocol($transport)->decide(
            $this->connection(),
            $this->request($questions),
            $this->thresholds()
        );

        self::assertSame(Outcome::Answered, $result->getOutcome());
        self::assertSame('', $result->getReason());
        self::assertCount(12, $result->getAnswers());
        self::assertNull($result->answer('not_asked'));
        $readable = $result->answer('readable');
        self::assertNotNull($readable);
        self::assertSame(0.1, $readable->probabilityOf('yes'));
        self::assertSame(Verdict::No, $readable->verdict($this->thresholds()));
        $readableChoice = $result->answer('readable_choice');
        self::assertNotNull($readableChoice);
        self::assertSame(['refund' => 1.0, 'repair' => 0.0], $readableChoice->getProbabilities());
        self::assertSame('refund', $readableChoice->chosen($this->thresholds()));
        $unreadable = ['missing', 'as_string', 'as_boolean', 'above_one', 'below_zero', 'not_an_object', 'unoffered',
            'short', 'choice_out_of_range', 'choice_as_list'];
        foreach ($unreadable as $questionId) {
            $answer = $result->answer($questionId);
            self::assertNotNull($answer, $questionId);
            self::assertFalse($answer->isReadable(), $questionId);
            self::assertSame(Verdict::Uncertain, $answer->verdict($this->thresholds()), $questionId);
        }
    }

    #[DataProvider('echoedModels')]
    public function testTheModelIsTakenFromTheAnswerOnlyWhenItFitsTheGrammar(mixed $echoed, string $expected): void
    {
        $transport = new RecordingTransport($this->delivered(200, self::json([
            'answers' => ['is_complaint' => ['noul' => 0.5]],
            'model' => $echoed,
        ])));

        $result = $this->protocol($transport)->decide(
            $this->connection(),
            $this->request([$this->yesNo('is_complaint')]),
            $this->thresholds()
        );

        self::assertSame($expected, $result->getModel());
        $this->assertCredentialOnlyInTheHeader($transport, $result);
    }

    /**
     * @return array<string, array{0: mixed, 1: string}>
     */
    public static function echoedModels(): array
    {
        return [
            'a version' => ['jev-1.13.0', 'jev-1.13.0'],
            'with a colon and an underscore' => ['laya_multilingual:2', 'laya_multilingual:2'],
            '128 characters' => [str_repeat('m', 128), str_repeat('m', 128)],
            'with a space' => ['jev latest', 'jev-latest'],
            'with a tag' => ['<b>jev</b>', 'jev-latest'],
            'with a slash' => ['vendor/jev', 'jev-latest'],
            '129 characters' => [str_repeat('m', 129), 'jev-latest'],
            'empty' => ['', 'jev-latest'],
            'a number' => [14, 'jev-latest'],
            'the credential' => [self::key(), 'jev-latest'],
            'holding the credential' => ['x-' . self::key(), 'jev-latest'],
        ];
    }

    public function testTokenCountsThatAreNotNonNegativeIntegersCountAsZero(): void
    {
        $transport = new RecordingTransport($this->delivered(
            200,
            '{"answers":{"is_complaint":{"noul":0.5}},"usage":{"input_tokens":-4,"output_tokens":"7"}}'
        ));

        $result = $this->protocol($transport)->decide(
            $this->connection(),
            $this->request([$this->yesNo('is_complaint')]),
            $this->thresholds()
        );

        self::assertSame(0, $result->getUsage()->getInputTokens());
        self::assertSame(0, $result->getUsage()->getOutputTokens());
    }

    public function testASecondPartThatTimesOutEndsTheDecisionAndTheThirdIsNeverSent(): void
    {
        $questions = $this->wideChoices(7);
        $transport = new RecordingTransport(
            $this->delivered(200, $this->choiceAnswers(array_slice($questions, 0, 3), 70, 7, 'jev-1.14.0')),
            $this->failed(TransportFailure::Timeout)
        );

        $result = $this->protocol($transport)->decide(
            $this->connection(),
            $this->request($questions),
            $this->thresholds()
        );

        self::assertCount(2, $transport->sent);
        self::assertSame(Outcome::TimedOut, $result->getOutcome());
        self::assertSame('timeout', $result->getReason());
        self::assertSame([], $result->getAnswers());
        self::assertSame(70, $result->getUsage()->getInputTokens());
        self::assertSame(7, $result->getUsage()->getOutputTokens());
        self::assertSame(2, $result->getUsage()->getRequests());
        self::assertSame('jev-latest', $result->getModel());
        $this->assertCredentialOnlyInTheHeader($transport, $result);
    }

    public function testACredentialThatCannotBeAHeaderValueIsRefusedWithoutBeingNamed(): void
    {
        $credential = "sk-unit-broken\r\nX-Injected: 1";
        $transport = new RecordingTransport();

        try {
            $this->protocol($transport)->decide(
                $this->connection($credential),
                $this->request([$this->yesNo('is_complaint')]),
                $this->thresholds()
            );
            self::fail('A credential holding a line break reached a request.');
        } catch (InvalidRequestException $exception) {
            self::assertStringNotContainsString('sk-unit-broken', $exception->getMessage());
            self::assertStringNotContainsString('X-Injected', $exception->getMessage());
        }
        self::assertSame([], $transport->sent);
    }

    /**
     * The credential is in the Authorization header of every request sent and in nothing else the test can see
     *
     * @param RecordingTransport $transport
     * @param DecisionResultInterface $result
     * @return void
     */
    private function assertCredentialOnlyInTheHeader(
        RecordingTransport $transport,
        DecisionResultInterface $result
    ): void {
        foreach ($transport->sent as $request) {
            self::assertStringNotContainsString(self::key(), $request->getPath());
            self::assertStringNotContainsString(self::key(), $request->getBody());
            self::assertStringNotContainsString(self::key(), $request->getConnection()->getEndpoint());
            foreach ($request->getHeaders() as $name => $value) {
                if ($name === 'Authorization') {
                    self::assertSame('Bearer ' . self::key(), $value);
                    continue;
                }
                self::assertStringNotContainsString(self::key(), $value);
            }
        }
        self::assertStringNotContainsString(self::key(), print_r($result, true));
        self::assertStringNotContainsString(self::key(), $result->getModel());
        self::assertStringNotContainsString(self::key(), $result->getProvider());
        self::assertStringNotContainsString(self::key(), $result->getReason());
        if ($result->getReason() !== '') {
            self::assertMatchesRegularExpression(Outcome::REASON_PATTERN, $result->getReason());
        }
    }

    /**
     * Wide choices c0, c1, …: three fit in one request beside a short state
     *
     * @param int $count
     * @return list<QuestionInterface>
     */
    private function wideChoices(int $count): array
    {
        $questions = [];
        for ($index = 0; $index < $count; $index++) {
            $questions[] = $this->wideChoice('c' . $index);
        }

        return $questions;
    }

    /**
     * An answer body that gives every option of every choice the same probability
     *
     * @param list<QuestionInterface> $questions
     * @param int $inputTokens
     * @param int $outputTokens
     * @param string $model
     * @return string
     */
    private function choiceAnswers(array $questions, int $inputTokens, int $outputTokens, string $model): string
    {
        $answers = [];
        foreach ($questions as $question) {
            $answers[$question->getId()] = [
                'type' => 'choice',
                'probabilities' => array_fill_keys(array_keys($question->getCriteria()), 0.03125),
            ];
        }

        return self::json([
            'answers' => $answers,
            'usage' => ['input_tokens' => $inputTokens, 'output_tokens' => $outputTokens],
            'model' => $model,
        ]);
    }

    /**
     * The question ids a sent body asks, in order
     *
     * @param string $body
     * @return list<string>
     */
    private function askedIds(string $body): array
    {
        $decoded = json_decode($body, true, 16, JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);
        self::assertIsArray($decoded['questions'] ?? null);

        return array_map('strval', array_keys($decoded['questions']));
    }

    /**
     * A choice of 32 options with criteria of 2000 characters: about 66 000 bytes on the wire
     *
     * @param string $id
     * @return QuestionInterface
     */
    private function wideChoice(string $id): QuestionInterface
    {
        $criteria = [];
        for ($option = 0; $option < 32; $option++) {
            $criteria['o' . $option] = str_repeat('c', 2000);
        }

        return $this->choice($id, $criteria);
    }

    /**
     * A state of `x` that makes the body asking every question exactly `$bytes` bytes long
     *
     * @param int $bytes
     * @param list<QuestionInterface> $questions
     * @return string
     */
    private function stateMakingOneBodyOf(int $bytes, array $questions): string
    {
        $base = strlen($this->requestBody()->body('x', 'jev-latest', $questions));

        return str_repeat('x', 1 + $bytes - $base);
    }
}
