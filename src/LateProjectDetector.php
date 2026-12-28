<?php

declare(strict_types=1);

namespace App;

use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Decides whether each open project is late, at risk or on track.
 *
 * Pure logic with no database access, so it is easy to unit test.
 * Simplification on purpose: each project gets a fixed number of shop
 * hours per working day (Monday to Friday), and work starts "today".
 */
final class LateProjectDetector
{
    public function __construct(private readonly float $dailyCapacityHours = 8.0)
    {
        if ($dailyCapacityHours <= 0) {
            throw new InvalidArgumentException('Daily capacity must be greater than zero.');
        }
    }

    public function assess(ProjectSnapshot $project, DateTimeImmutable $today): ProjectAssessment
    {
        $today = $today->setTime(0, 0);
        $estimatedFinish = $this->estimateFinish($project->remainingHours, $today);
        $slack = self::workingDaysBetween($estimatedFinish, $project->dueDate);

        if ($project->remainingHours <= 0) {
            $status = ProjectStatus::OnTrack;
        } elseif ($today > $project->dueDate) {
            $status = ProjectStatus::Late;
        } elseif ($estimatedFinish > $project->dueDate) {
            $status = ProjectStatus::AtRisk;
        } else {
            $status = ProjectStatus::OnTrack;
        }

        return new ProjectAssessment($project, $status, $estimatedFinish, $slack);
    }

    /**
     * Assess many projects and return them with the most urgent first.
     *
     * @param iterable<ProjectSnapshot> $projects
     * @return list<ProjectAssessment>
     */
    public function assessAll(iterable $projects, DateTimeImmutable $today): array
    {
        $result = [];
        foreach ($projects as $project) {
            $result[] = $this->assess($project, $today);
        }

        usort(
            $result,
            static fn (ProjectAssessment $a, ProjectAssessment $b): int => [$a->slackDays, $a->project->code]
                <=> [$b->slackDays, $b->project->code]
        );

        return $result;
    }

    /**
     * The working day on which the remaining hours run out.
     * 8 h left with 8 h/day means the work ends today.
     */
    public function estimateFinish(float $remainingHours, DateTimeImmutable $today): DateTimeImmutable
    {
        $day = self::nextWorkingDay($today->setTime(0, 0));
        if ($remainingHours <= 0) {
            return $day;
        }

        $daysNeeded = (int) ceil(round($remainingHours / $this->dailyCapacityHours, 6));
        for ($i = 1; $i < $daysNeeded; $i++) {
            $day = self::nextWorkingDay($day->modify('+1 day'));
        }

        return $day;
    }

    /**
     * Signed count of working days after $from up to and including $to.
     * Positive when $to is later than $from, negative when it is earlier.
     */
    public static function workingDaysBetween(DateTimeImmutable $from, DateTimeImmutable $to): int
    {
        $from = $from->setTime(0, 0);
        $to = $to->setTime(0, 0);
        if ($from == $to) {
            return 0;
        }

        $sign = $to > $from ? 1 : -1;
        [$start, $end] = $sign === 1 ? [$from, $to] : [$to, $from];

        $count = 0;
        for ($day = $start->modify('+1 day'); $day <= $end; $day = $day->modify('+1 day')) {
            if (self::isWorkingDay($day)) {
                $count++;
            }
        }

        return $sign * $count;
    }

    private static function nextWorkingDay(DateTimeImmutable $day): DateTimeImmutable
    {
        while (!self::isWorkingDay($day)) {
            $day = $day->modify('+1 day');
        }

        return $day;
    }

    private static function isWorkingDay(DateTimeImmutable $day): bool
    {
        return (int) $day->format('N') <= 5;
    }
}
