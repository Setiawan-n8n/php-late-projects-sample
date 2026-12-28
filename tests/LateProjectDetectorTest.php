<?php

declare(strict_types=1);

namespace Tests;

use App\LateProjectDetector;
use App\ProjectSnapshot;
use App\ProjectStatus;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LateProjectDetectorTest extends TestCase
{
    private const MONDAY = '2027-01-11';

    private LateProjectDetector $detector;

    protected function setUp(): void
    {
        $this->detector = new LateProjectDetector(8.0);
    }

    /** @return array<string, array{string, float, string}> */
    public static function finishCases(): array
    {
        return [
            'one full day ends today'        => ['2027-01-11', 8.0, '2027-01-11'],
            'a little more spills over'      => ['2027-01-11', 8.5, '2027-01-12'],
            'friday work continues monday'   => ['2027-01-15', 16.0, '2027-01-18'],
            'saturday start moves to monday' => ['2027-01-16', 4.0, '2027-01-18'],
            'nothing left ends today'        => ['2027-01-11', 0.0, '2027-01-11'],
        ];
    }

    #[DataProvider('finishCases')]
    public function testEstimateFinishSkipsWeekends(string $today, float $hours, string $expected): void
    {
        $finish = $this->detector->estimateFinish($hours, new DateTimeImmutable($today));

        self::assertSame($expected, $finish->format('Y-m-d'));
    }

    public function testWorkingDaysBetweenIsSignedAndSkipsWeekends(): void
    {
        $friday = new DateTimeImmutable('2027-01-08');
        $tuesday = new DateTimeImmutable('2027-01-12');

        self::assertSame(2, LateProjectDetector::workingDaysBetween($friday, $tuesday));
        self::assertSame(-2, LateProjectDetector::workingDaysBetween($tuesday, $friday));
        self::assertSame(0, LateProjectDetector::workingDaysBetween($friday, $friday));
    }

    public function testProjectPastItsDueDateWithWorkLeftIsLate(): void
    {
        $result = $this->detector->assess($this->project('2027-01-08', 12.0), new DateTimeImmutable(self::MONDAY));

        self::assertSame(ProjectStatus::Late, $result->status);
        self::assertSame(-2, $result->slackDays);
    }

    public function testProjectThatCannotFinishInTimeIsAtRisk(): void
    {
        // 30 h = 4 working days: Mon to Thu. Due Wednesday.
        $result = $this->detector->assess($this->project('2027-01-13', 30.0), new DateTimeImmutable(self::MONDAY));

        self::assertSame(ProjectStatus::AtRisk, $result->status);
        self::assertSame('2027-01-14', $result->estimatedFinish->format('Y-m-d'));
        self::assertSame(-1, $result->slackDays);
    }

    public function testProjectFinishingOnItsDueDateIsOnTrack(): void
    {
        $result = $this->detector->assess($this->project('2027-01-13', 24.0), new DateTimeImmutable(self::MONDAY));

        self::assertSame(ProjectStatus::OnTrack, $result->status);
        self::assertSame(0, $result->slackDays);
    }

    public function testFinishedProjectIsNeverLate(): void
    {
        $result = $this->detector->assess($this->project('2027-01-01', 0.0), new DateTimeImmutable(self::MONDAY));

        self::assertSame(ProjectStatus::OnTrack, $result->status);
    }

    public function testAssessAllPutsTheMostUrgentFirst(): void
    {
        $results = $this->detector->assessAll([
            $this->project('2027-01-29', 8.0, 'C'),
            $this->project('2027-01-08', 8.0, 'A'),
            $this->project('2027-01-13', 30.0, 'B'),
        ], new DateTimeImmutable(self::MONDAY));

        self::assertSame(['A', 'B', 'C'], array_map(static fn ($r) => $r->project->code, $results));
    }

    public function testCapacityMustBePositive(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new LateProjectDetector(0);
    }

    private function project(string $due, float $remainingHours, string $code = 'MLD-TEST'): ProjectSnapshot
    {
        return new ProjectSnapshot(1, $code, 'Test Customer', new DateTimeImmutable($due), $remainingHours, 3, 1);
    }
}
