<?php

namespace App\Services;

use App\Models\Ballot;
use App\Models\Candidate;
use App\Models\Election;
use App\Models\Position;
use App\Models\Student;
use App\Models\Vote;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

class BallotService
{
    public const CAMPUS_WIDE_POSITIONS = ['president', 'vice president'];
    public const INSTITUTE_POSITIONS = ['senator', 'governor', 'vice governor'];

    public static function signatureHash(string $studentId, int $electionId): string
    {
        $secret = (string)(env('BALLOT_HMAC_SECRET') ?: config('app.key') ?: 'cpsc-fallback-key');
        $nonce = bin2hex(random_bytes(16));
        return hash_hmac('sha256', "{$electionId}|{$studentId}|{$nonce}|" . microtime(true), $secret);
    }

    public static function csvSafeCell(mixed $value): string
    {
        $str = (string)$value;
        if ($str !== '' && in_array($str[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $str;
        }
        return $str;
    }

    /**
     * Load all eligible positions & approved candidates for a student in a single query.
     *
     * @return array{positions: array<int, array<string, mixed>>, candidates_by_position: array<int, array<int, Candidate>>}
     */
    public function eligiblePositionsAndCandidates(int $electionId, string $studentInstitute): array
    {
        if ($electionId <= 0) {
            return ['positions' => [], 'candidates_by_position' => []];
        }

        $candidates = Candidate::query()
            ->with(['student', 'position', 'party'])
            ->where('election_id', $electionId)
            ->where('approved', true)
            ->get()
            ->filter(function (Candidate $cand) use ($studentInstitute): bool {
                $posName = strtolower(trim((string)($cand->position?->position_name ?? '')));
                if (in_array($posName, self::CAMPUS_WIDE_POSITIONS, true)) {
                    return true;
                }
                if (in_array($posName, self::INSTITUTE_POSITIONS, true)) {
                    return ($cand->student?->institute_name ?? '') === $studentInstitute;
                }
                return false;
            })
            ->sortBy([
                fn (Candidate $c) => Position::priority((string)($c->position?->position_name ?? '')),
                fn (Candidate $c) => strtolower((string)($c->position?->position_name ?? '')),
                fn (Candidate $c) => strtolower((string)($c->student?->last_name ?? '')),
                fn (Candidate $c) => strtolower((string)($c->student?->first_name ?? '')),
            ]);

        $positions = [];
        $candidatesByPosition = [];

        foreach ($candidates as $cand) {
            $pid = (int)$cand->position_id;
            if (!isset($positions[$pid])) {
                $positions[$pid] = [
                    'position_id' => $pid,
                    'position_name' => $cand->position->position_name,
                    'description' => $cand->position->description ?? '',
                ];
                $candidatesByPosition[$pid] = [];
            }
            $candidatesByPosition[$pid][] = $cand;
        }

        return [
            'positions' => array_values($positions),
            'candidates_by_position' => $candidatesByPosition,
        ];
    }

    /**
     * Atomically validate and cast a ballot, enforcing institute eligibility,
     * active student/term/window, one ballot per election, and one vote per position.
     *
     * @param mixed $votesInput
     * @return array<string, mixed>
     */
    public function castBallot(Student $student, int $electionId, mixed $votesInput, ?Carbon $now = null): array
    {
        if ($electionId <= 0) {
            return ['ok' => false, 'error' => 'Invalid election selected.'];
        }
        if (!is_array($votesInput) || empty($votesInput)) {
            return ['ok' => false, 'error' => 'Please select at least one candidate before submitting your ballot.'];
        }

        $now = $now ?? now();

        try {
            return DB::transaction(function () use ($student, $electionId, $votesInput, $now): array {
                $lockedStudent = Student::query()
                    ->where('student_id', $student->student_id)
                    ->lockForUpdate()
                    ->first();

                if (!$lockedStudent || $lockedStudent->status !== 'active') {
                    return ['ok' => false, 'error' => 'Your student account is not active.'];
                }

                $election = Election::query()->find($electionId);
                if (
                    !$election
                    || $election->school_year !== $lockedStudent->school_year
                    || $election->semester !== $lockedStudent->semester
                ) {
                    return ['ok' => false, 'error' => 'You cannot submit a ballot for an election outside your registered school year and semester.'];
                }

                if (!$now->betweenIncluded($election->start_at, $election->end_at)) {
                    return ['ok' => false, 'error' => 'This election is not currently open for voting.'];
                }

                $alreadyVoted = Ballot::query()
                    ->where('election_id', $electionId)
                    ->where('student_id', $lockedStudent->student_id)
                    ->exists();

                if ($alreadyVoted) {
                    return ['ok' => false, 'already_voted' => true, 'error' => 'You have already cast your ballot in this election.'];
                }

                $validatedVotes = [];
                $seenPositions = [];

                foreach ($votesInput as $positionIdRaw => $candidateIdRaw) {
                    $positionId = (int)$positionIdRaw;
                    $candidateId = (int)$candidateIdRaw;
                    if ($candidateId <= 0 || isset($seenPositions[$positionId])) {
                        continue;
                    }

                    $cand = Candidate::query()
                        ->with(['position', 'student'])
                        ->where('candidate_id', $candidateId)
                        ->where('position_id', $positionId)
                        ->where('election_id', $electionId)
                        ->where('approved', true)
                        ->first();

                    if (!$cand || !$cand->position || !$cand->student) {
                        return ['ok' => false, 'error' => 'Invalid or ineligible candidate detected. Your ballot was not submitted.'];
                    }

                    $posName = strtolower(trim($cand->position->position_name));
                    $isEligible = in_array($posName, self::CAMPUS_WIDE_POSITIONS, true)
                        || (
                            in_array($posName, self::INSTITUTE_POSITIONS, true)
                            && $cand->student->institute_name === $lockedStudent->institute_name
                        );

                    if (!$isEligible) {
                        return ['ok' => false, 'error' => 'You are not eligible to vote for a candidate outside your institute.'];
                    }

                    $seenPositions[$positionId] = true;
                    $validatedVotes[] = [
                        'position_id' => $positionId,
                        'candidate_id' => $candidateId,
                    ];
                }

                if (empty($validatedVotes)) {
                    return ['ok' => false, 'error' => 'No valid votes were submitted. Please select at least one candidate.'];
                }

                $signatureHash = self::signatureHash($lockedStudent->student_id, $electionId);

                $ballot = Ballot::query()->create([
                    'election_id' => $electionId,
                    'student_id' => $lockedStudent->student_id,
                    'submitted_at' => $now,
                    'signature_hash' => $signatureHash,
                ]);

                foreach ($validatedVotes as $v) {
                    Vote::query()->create([
                        'ballot_id' => $ballot->ballot_id,
                        'position_id' => $v['position_id'],
                        'candidate_id' => $v['candidate_id'],
                        'cast_at' => $now,
                    ]);
                }

                // Anonymous participation receipt (never lists secret picks next to voter name)
                return [
                    'ok' => true,
                    'ballot_id' => $ballot->ballot_id,
                    'election_id' => $electionId,
                    'election_name' => $election->name,
                    'submitted_at' => $now->format('Y-m-d H:i:s'),
                    'positions_filled' => count($validatedVotes),
                    'receipt_code' => strtoupper(substr($signatureHash, 0, 12)),
                ];
            });
        } catch (Throwable $e) {
            report($e);
            return ['ok' => false, 'error' => 'An error occurred while recording your ballot. Please try again.'];
        }
    }
}
