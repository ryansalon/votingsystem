<?php

namespace App\Services;

use App\Models\Ballot;
use App\Models\Candidate;
use App\Models\Election;
use App\Models\Position;
use App\Models\Student;
use App\Models\Vote;
use App\Models\VoterParticipation;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

class BallotService
{
    public const CAMPUS_WIDE_POSITIONS = ['president', 'vice president'];
    public const INSTITUTE_POSITIONS = ['senator', 'governor', 'vice governor'];

    /**
     * Generate a non-deterministic HMAC-SHA256 digest with zero voter identity inputs.
     */
    public static function signatureHash(int|string $electionIdOrLegacy, ?int $legacyElectionId = null): string
    {
        $electionId = $legacyElectionId ?? (int)$electionIdOrLegacy;
        $secret = (string)(config('voting.hmac_secret') ?: config('app.key') ?: 'cpsc-fallback-key');
        $nonce = bin2hex(random_bytes(16));
        return hash_hmac('sha256', "{$electionId}|{$nonce}|" . hrtime(true), $secret);
    }

    /**
     * Round ballot timestamps to coarse buckets to prevent DBA timing correlation
     * between voter_participation.voted_at and anonymous ballot.submitted_at.
     */
    public static function timestampBucket(Carbon $time): Carbon
    {
        $bucketMinutes = max(1, (int)config('voting.timestamp_bucket_minutes', 5));
        $floored = $time->copy()->startOfMinute();
        return $floored->subMinutes($floored->minute % $bucketMinutes);
    }

    public static function csvSafeCell(mixed $value): string
    {
        $str = (string)$value;
        if ($str !== '' && in_array($str[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $str;
        }
        return $str;
    }

    public static function forgetBallotCache(?int $electionId = null): void
    {
        if ($electionId !== null && $electionId > 0) {
            $verKey = "ballot:ver:{$electionId}";
            Cache::forever($verKey, ((int)Cache::get($verKey, 1)) + 1);
            return;
        }
        $globalKey = 'ballot:ver:global';
        Cache::forever($globalKey, ((int)Cache::get($globalKey, 1)) + 1);
    }

    /**
     * Load all eligible positions & approved candidates for a student, cached per (election, institute).
     *
     * @return array{positions: array<int, array<string, mixed>>, candidates_by_position: array<int, array<int, Candidate>>}
     */
    public function eligiblePositionsAndCandidates(int $electionId, string $studentInstitute): array
    {
        if ($electionId <= 0) {
            return ['positions' => [], 'candidates_by_position' => []];
        }

        $ttl = (int)config('voting.ballot_cache_seconds', 60);
        $ver = (int)Cache::get("ballot:ver:{$electionId}", 1);
        $gVer = (int)Cache::get('ballot:ver:global', 1);
        $cacheKey = "ballot:eligible:{$electionId}:v{$ver}:g{$gVer}:" . md5($studentInstitute);

        $loader = function () use ($electionId, $studentInstitute): array {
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
        };

        return $ttl > 0 ? Cache::remember($cacheKey, $ttl, $loader) : $loader();
    }

    /**
     * Atomically validate and cast a secret ballot using split-ledger privacy:
     * 1) voter_participation enforces one vote per student without linking to ballot_id
     * 2) anonymous ballot + batch vote rows carry zero student_id and coarse 5-min timestamps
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

        // Normalize & deduplicate submitted votes before entering transaction
        $submittedPairs = [];
        foreach ($votesInput as $positionIdRaw => $candidateIdRaw) {
            $positionId = (int)$positionIdRaw;
            $candidateId = (int)$candidateIdRaw;
            if ($positionId > 0 && $candidateId > 0 && !isset($submittedPairs[$positionId])) {
                $submittedPairs[$positionId] = $candidateId;
            }
        }

        if (empty($submittedPairs)) {
            return ['ok' => false, 'error' => 'No valid votes were submitted. Please select at least one candidate.'];
        }

        // Pre-validate election & candidate eligibility in 2 lightweight queries outside lock
        $election = Election::query()->find($electionId);
        if (
            !$election
            || $election->school_year !== $student->school_year
            || $election->semester !== $student->semester
        ) {
            return ['ok' => false, 'error' => 'You cannot submit a ballot for an election outside your registered school year and semester.'];
        }

        if (!$now->betweenIncluded($election->start_at, $election->end_at)) {
            return ['ok' => false, 'error' => 'This election is not currently open for voting.'];
        }

        $candidatesMap = Candidate::query()
            ->with(['position', 'student'])
            ->where('election_id', $electionId)
            ->where('approved', true)
            ->whereIn('candidate_id', array_values($submittedPairs))
            ->get()
            ->keyBy('candidate_id');

        $validatedVotes = [];
        foreach ($submittedPairs as $positionId => $candidateId) {
            $cand = $candidatesMap->get($candidateId);
            if (!$cand || (int)$cand->position_id !== $positionId || !$cand->position || !$cand->student) {
                return ['ok' => false, 'error' => 'Invalid or ineligible candidate detected. Your ballot was not submitted.'];
            }

            $posName = strtolower(trim($cand->position->position_name));
            $isEligible = in_array($posName, self::CAMPUS_WIDE_POSITIONS, true)
                || (
                    in_array($posName, self::INSTITUTE_POSITIONS, true)
                    && $cand->student->institute_name === $student->institute_name
                );

            if (!$isEligible) {
                return ['ok' => false, 'error' => 'You are not eligible to vote for a candidate outside your institute.'];
            }

            $validatedVotes[] = [
                'position_id' => $positionId,
                'candidate_id' => $candidateId,
            ];
        }

        try {
            return DB::transaction(function () use ($student, $election, $electionId, $validatedVotes, $now): array {
                $freshStudent = Student::query()
                    ->where('student_id', $student->student_id)
                    ->first(['student_id', 'status', 'school_year', 'semester', 'institute_name']);

                if (!$freshStudent || $freshStudent->status !== 'active') {
                    return ['ok' => false, 'error' => 'Your student account is not active.'];
                }
                if (
                    $freshStudent->school_year !== $election->school_year
                    || $freshStudent->semester !== $election->semester
                ) {
                    return ['ok' => false, 'error' => 'You cannot submit a ballot for an election outside your registered school year and semester.'];
                }

                // Atomic check-in via UNIQUE(election_id, student_id) — prevents double voting under concurrency
                try {
                    VoterParticipation::query()->create([
                        'election_id' => $electionId,
                        'student_id' => $freshStudent->student_id,
                        'voted_at' => $now,
                    ]);
                } catch (QueryException $e) {
                    if ($this->isUniqueConstraintViolation($e)) {
                        return [
                            'ok' => false,
                            'already_voted' => true,
                            'error' => 'You have already cast your ballot in this election.',
                        ];
                    }
                    throw $e;
                }

                // Air-gapped anonymous ballot box: zero student_id, rounded 5-min timestamp bucket
                $signatureHash = self::signatureHash($electionId);
                $receiptCode = strtoupper(substr($signatureHash, 0, 12));
                $bucketTime = self::timestampBucket($now);

                $ballot = Ballot::query()->create([
                    'election_id' => $electionId,
                    'submitted_at' => $bucketTime,
                    'signature_hash' => $signatureHash,
                    'receipt_code' => $receiptCode,
                ]);

                $voteRows = [];
                $bucketSql = $bucketTime->format('Y-m-d H:i:s');
                foreach ($validatedVotes as $v) {
                    $voteRows[] = [
                        'ballot_id' => $ballot->ballot_id,
                        'position_id' => $v['position_id'],
                        'candidate_id' => $v['candidate_id'],
                        'cast_at' => $bucketSql,
                    ];
                }
                Vote::query()->insert($voteRows);

                return [
                    'ok' => true,
                    'election_id' => $electionId,
                    'election_name' => $election->name,
                    'submitted_at' => $now->format('Y-m-d H:i:s'),
                    'batch_window' => $bucketTime->format('M j, Y · g:i A'),
                    'positions_filled' => count($validatedVotes),
                    'receipt_code' => $receiptCode,
                ];
            }, 3);
        } catch (Throwable $e) {
            report($e);
            return ['ok' => false, 'error' => 'An error occurred while recording your ballot. Please try again.'];
        }
    }

    /**
     * Verify an anonymous 12-character confirmation code without exposing identity or candidate picks.
     *
     * @return array<string, mixed>|null
     */
    public function verifyReceipt(string $rawCode): ?array
    {
        $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', trim($rawCode)) ?? '');
        if (strlen($code) < 8 || strlen($code) > 16) {
            return null;
        }

        $ballot = Ballot::query()
            ->with('election')
            ->withCount('votes')
            ->where('receipt_code', $code)
            ->first();

        if (!$ballot || !$ballot->election) {
            return null;
        }

        return [
            'receipt_code' => $ballot->receipt_code,
            'election_name' => $ballot->election->name,
            'school_year' => $ballot->election->school_year,
            'semester' => $ballot->election->semester,
            'batch_window' => $ballot->submitted_at?->format('M j, Y · g:i A') ?? 'Recorded',
            'positions_recorded' => (int)$ballot->votes_count,
        ];
    }

    private function isUniqueConstraintViolation(QueryException $e): bool
    {
        $sqlState = (string)($e->errorInfo[0] ?? $e->getCode());
        $driverCode = (int)($e->errorInfo[1] ?? 0);
        return $sqlState === '23000' || $driverCode === 1062 || $driverCode === 19;
    }
}
