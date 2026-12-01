<?php

namespace App\Services;

use App\Models\Ballot;
use App\Models\Candidate;
use App\Models\Election;
use App\Models\Notification;
use App\Models\PendingRequest;
use App\Models\Position;
use App\Models\Student;
use App\Models\User;
use App\Models\Vote;
use App\Models\VoterParticipation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Throwable;

class ApprovalService
{
    public const ALLOWED_TABLES = [
        'student' => 'student_id',
        'candidate' => 'candidate_id',
        'election' => 'election_id',
        'positions' => 'position_id',
        'party' => 'party_id',
        'institute' => 'institute_id',
    ];

    public function hasOverlappingElection(string $startAt, string $endAt, ?int $excludeElectionId = null): bool
    {
        return Election::query()
            ->when($excludeElectionId, fn ($q) => $q->where('election_id', '!=', $excludeElectionId))
            ->where(function ($q) use ($startAt, $endAt) {
                $q->where(fn ($sub) => $sub->where('start_at', '<=', $startAt)->where('end_at', '>=', $startAt))
                    ->orWhere(fn ($sub) => $sub->where('start_at', '<=', $endAt)->where('end_at', '>=', $endAt))
                    ->orWhere(fn ($sub) => $sub->where('start_at', '>=', $startAt)->where('end_at', '<=', $endAt));
            })
            ->exists();
    }

    public function submitRequest(string $action, string $table, mixed $targetId, array $data, int $userId): PendingRequest
    {
        if (!in_array($action, ['create', 'update', 'delete'], true)) {
            throw new InvalidArgumentException('Unsupported pending request action.');
        }
        if (!array_key_exists($table, self::ALLOWED_TABLES)) {
            throw new InvalidArgumentException('Target table not allowed.');
        }

        return PendingRequest::query()->create([
            'action_type' => $action,
            'target_table' => $table,
            'target_id' => $targetId === null ? null : (string)$targetId,
            'request_data' => json_encode($data),
            'requested_by' => $userId,
            'status' => 'pending',
            'created_at' => now(),
        ]);
    }

    public function approveRequest(int $requestId, int $adminId): array
    {
        try {
            $result = DB::transaction(function () use ($requestId, $adminId): array {
                $req = PendingRequest::query()->where('id', $requestId)->lockForUpdate()->first();
                if (!$req || strtolower((string)$req->status) !== 'pending') {
                    return ['ok' => false, 'error' => 'Request not found or already processed.'];
                }

                $action = (string)$req->action_type;
                $table = (string)$req->target_table;
                $targetId = $req->target_id;

                if (!in_array($action, ['create', 'update', 'delete'], true)) {
                    return ['ok' => false, 'error' => 'Unsupported request action type.'];
                }
                if (!array_key_exists($table, self::ALLOWED_TABLES)) {
                    return ['ok' => false, 'error' => 'Invalid target table.'];
                }

                $pk = self::ALLOWED_TABLES[$table];
                $data = $req->decodedData();

                if ($action === 'update' && $table === 'candidate' && !empty($data['toggle_approval'])) {
                    $cand = Candidate::query()->find($targetId);
                    if ($cand) {
                        if (
                            Vote::query()->where('candidate_id', $cand->candidate_id)->exists()
                            || Ballot::query()->where('election_id', $cand->election_id)->exists()
                        ) {
                            return ['ok' => false, 'error' => 'Cannot change candidate approval once ballots have been cast in this election.'];
                        }
                        $cand->approved = !$cand->approved;
                        $cand->save();
                    }
                } elseif ($action === 'update') {
                    if ($err = $this->validateBusinessRules($table, 'update', $targetId, $data)) {
                        return ['ok' => false, 'error' => $err];
                    }
                    if ($table === 'election') {
                        $data['user_id'] = $this->resolveAdminUserId($adminId);
                    }
                    $filtered = $this->filterColumns($table, $data);
                    if (empty($filtered)) {
                        return ['ok' => false, 'error' => 'No valid columns to update.'];
                    }
                    DB::table($table)->where($pk, $targetId)->update($filtered);
                } elseif ($action === 'create') {
                    if ($err = $this->validateBusinessRules($table, 'create', null, $data)) {
                        return ['ok' => false, 'error' => $err];
                    }
                    if ($table === 'election') {
                        $data['user_id'] = $this->resolveAdminUserId($adminId);
                    }
                    $filtered = $this->filterColumns($table, $data);
                    if (empty($filtered)) {
                        return ['ok' => false, 'error' => 'No valid columns to insert.'];
                    }
                    DB::table($table)->insert($filtered);
                } elseif ($action === 'delete') {
                    if ($table === 'candidate') {
                        $cand = Candidate::query()->find($targetId);
                        if ($cand && (
                            Vote::query()->where('candidate_id', $cand->candidate_id)->exists()
                            || Ballot::query()->where('election_id', $cand->election_id)->exists()
                        )) {
                            return ['ok' => false, 'error' => 'Cannot delete a candidate once ballots have been cast in this election.'];
                        }
                    } elseif ($table === 'student') {
                        $candRows = Candidate::query()
                            ->where('student_id', $targetId)
                            ->get(['candidate_id', 'election_id']);
                        $hasProtectedCand = $candRows->isNotEmpty() && (
                            Vote::query()->whereIn('candidate_id', $candRows->pluck('candidate_id'))->exists()
                            || Ballot::query()->whereIn('election_id', $candRows->pluck('election_id')->unique())->exists()
                        );
                        if (
                            VoterParticipation::query()->where('student_id', $targetId)->exists()
                            || $hasProtectedCand
                        ) {
                            return ['ok' => false, 'error' => 'Cannot delete a student who has already voted or is a candidate in an election with cast ballots.'];
                        }
                    } elseif ($table === 'positions') {
                        if (
                            Candidate::query()->where('position_id', $targetId)->exists()
                            || Vote::query()->where('position_id', $targetId)->exists()
                        ) {
                            return ['ok' => false, 'error' => 'Cannot delete a position while candidates or cast votes are linked to it.'];
                        }
                    } elseif ($table === 'election') {
                        if (
                            Candidate::query()->where('election_id', $targetId)->exists()
                            || Ballot::query()->where('election_id', $targetId)->exists()
                        ) {
                            return ['ok' => false, 'error' => 'Cannot delete an election with filed candidates or cast ballots via approval queue. An administrator must use Force Delete on the Elections page.'];
                        }
                    }
                    DB::table($table)->where($pk, $targetId)->delete();
                }

                $updated = PendingRequest::query()
                    ->where('id', $requestId)
                    ->where('status', 'pending')
                    ->update([
                        'status' => 'approved',
                        'approved_by' => $adminId,
                        'approved_at' => now(),
                    ]);

                if ($updated !== 1) {
                    return ['ok' => false, 'error' => 'Request was already processed concurrently.'];
                }

                return ['ok' => true, 'request' => $req];
            });

            if ($result['ok']) {
                $req = $result['request'];
                if (in_array($req->target_table, ['candidate', 'party', 'election'], true)) {
                    BallotService::forgetBallotCache();
                    $data = $req->decodedData();
                    if (!empty($data['election_id'])) {
                        TallyService::forgetCache((int)$data['election_id']);
                    } elseif ($req->target_table === 'election' && $req->target_id) {
                        TallyService::forgetCache((int)$req->target_id);
                    }
                }
                $this->notifyStaff($req, 'approved');
                return ['ok' => true, 'message' => 'Request approved successfully.'];
            }

            return $result;
        } catch (Throwable $e) {
            report($e);
            return ['ok' => false, 'error' => 'Error approving request.'];
        }
    }

    public function rejectRequest(int $requestId, int $adminId): array
    {
        $req = PendingRequest::query()->find($requestId);
        $updated = PendingRequest::query()
            ->where('id', $requestId)
            ->where('status', 'pending')
            ->update([
                'status' => 'rejected',
                'approved_by' => $adminId,
                'approved_at' => now(),
            ]);

        if ($updated !== 1 || !$req) {
            return ['ok' => false, 'error' => 'Request not found or already processed.'];
        }

        $this->notifyStaff($req, 'rejected');
        return ['ok' => true, 'message' => 'Request rejected successfully.'];
    }

    private function validateBusinessRules(string $table, string $action, mixed $targetId, array $data): ?string
    {
        if ($table === 'election' && in_array($action, ['create', 'update'], true)) {
            $startAt = (string)($data['start_at'] ?? '');
            $endAt = (string)($data['end_at'] ?? '');
            $semester = (string)($data['semester'] ?? '');
            if ($startAt === '' || $endAt === '' || strtotime($endAt) <= strtotime($startAt)) {
                return 'Election end date must be after start date.';
            }
            if ($semester !== '' && !in_array($semester, ['1st', '2nd'], true)) {
                return 'Invalid election semester.';
            }
            $excludeId = ($action === 'update' && $targetId !== null) ? (int)$targetId : null;
            if ($action === 'update' && $excludeId !== null) {
                $existingElection = Election::query()->find($excludeId);
                if ($existingElection) {
                    $hasBallots = Ballot::query()->where('election_id', $excludeId)->exists();
                    $statusNow = $existingElection->computedStatus();
                    if ($hasBallots || in_array($statusNow, ['active', 'completed'], true)) {
                        $newSy = (string) ($data['school_year'] ?? $existingElection->school_year);
                        $newSem = (string) ($data['semester'] ?? $existingElection->semester);
                        if ($newSy !== $existingElection->school_year || $newSem !== $existingElection->semester) {
                            return 'Cannot change school year or semester once an election is active, completed, or has cast ballots.';
                        }
                        if ($statusNow === 'completed') {
                            $newStart = \Illuminate\Support\Carbon::parse($startAt);
                            $newEnd = \Illuminate\Support\Carbon::parse($endAt);
                            if (!$newStart->equalTo($existingElection->start_at) || !$newEnd->equalTo($existingElection->end_at)) {
                                return 'Cannot modify the polling schedule of a completed election.';
                            }
                        }
                    }
                }
            }
            if ($this->hasOverlappingElection($startAt, $endAt, $excludeId)) {
                return 'Election dates overlap with an existing election.';
            }
        }

        if ($table === 'candidate' && in_array($action, ['create', 'update'], true)) {
            $studentId = (string)($data['student_id'] ?? '');
            $electionId = (int)($data['election_id'] ?? 0);
            $positionId = (int)($data['position_id'] ?? 0);
            $partyId = (int)($data['party_id'] ?? 0);
            $excludeCandId = ($action === 'update' && $targetId !== null) ? (int)$targetId : null;

            if ($action === 'update' && $excludeCandId !== null) {
                $existingCand = Candidate::query()->find($excludeCandId);
                if ($existingCand && (
                    Vote::query()->where('candidate_id', $existingCand->candidate_id)->exists()
                    || Ballot::query()->where('election_id', $existingCand->election_id)->exists()
                )) {
                    $structuralChanged = ($studentId !== '' && $studentId !== $existingCand->student_id)
                        || ($positionId > 0 && $positionId !== (int) $existingCand->position_id)
                        || ($electionId > 0 && $electionId !== (int) $existingCand->election_id)
                        || ((bool) $existingCand->approved && array_key_exists('approved', $data) && !$data['approved']);
                    if ($structuralChanged) {
                        return 'Cannot change candidate student, position, election, or revoke approval once ballots have been cast.';
                    }
                }
            }

            $studentRow = null;
            if ($studentId !== '' && $electionId > 0) {
                $dup = Candidate::query()
                    ->where('student_id', $studentId)
                    ->where('election_id', $electionId)
                    ->when($excludeCandId, fn ($q) => $q->where('candidate_id', '!=', $excludeCandId))
                    ->exists();
                if ($dup) {
                    return 'Student is already a candidate in this election.';
                }

                $studentRow = Student::query()->where('student_id', $studentId)->first(['school_year', 'semester', 'status', 'institute_name']);
                $electionRow = Election::query()->where('election_id', $electionId)->first(['school_year', 'semester']);
                if (!$studentRow || !$electionRow || $studentRow->school_year !== $electionRow->school_year || $studentRow->semester !== $electionRow->semester) {
                    return 'Student term (school year and semester) does not match election term.';
                }
                if ($studentRow->status !== 'active') {
                    return 'Only active students may be promoted as candidates.';
                }
            }

            if ($partyId > 0 && $positionId > 0 && $electionId > 0) {
                $positionRow = Position::query()->find($positionId);
                $isInstitutePos = $positionRow && in_array(
                    strtolower(trim((string) $positionRow->position_name)),
                    BallotService::INSTITUTE_POSITIONS,
                    true
                );

                $partyDup = Candidate::query()
                    ->where('candidate.party_id', $partyId)
                    ->where('candidate.position_id', $positionId)
                    ->where('candidate.election_id', $electionId)
                    ->when($excludeCandId, fn ($q) => $q->where('candidate.candidate_id', '!=', $excludeCandId))
                    ->when($isInstitutePos && $studentRow, function ($q) use ($studentRow) {
                        $q->join('student', 'candidate.student_id', '=', 'student.student_id')
                            ->where('student.institute_name', $studentRow->institute_name);
                    })
                    ->exists();
                if ($partyDup) {
                    return $isInstitutePos && $studentRow
                        ? "This party already has a candidate for {$positionRow->position_name} in {$studentRow->institute_name} for the selected election."
                        : 'This party already has a candidate for this position in the selected election.';
                }
            }
        }

        return null;
    }

    private function filterColumns(string $table, array $data): array
    {
        $validColumns = Schema::getColumnListing($table);
        $filtered = [];
        foreach ($data as $col => $val) {
            if (is_string($col) && preg_match('/^[a-z_][a-z0-9_]*$/i', $col) && in_array($col, $validColumns, true)) {
                $filtered[$col] = $val;
            }
        }
        return $filtered;
    }

    private function resolveAdminUserId(int $adminId): ?int
    {
        if (User::query()->where('user_id', $adminId)->exists()) {
            return $adminId;
        }
        $fallback = User::query()->orderBy('user_id')->value('user_id');
        return $fallback !== null ? (int)$fallback : null;
    }

    private function notifyStaff(PendingRequest $req, string $action): void
    {
        if (!User::query()->where('user_id', $req->requested_by)->exists()) {
            return;
        }
        Notification::query()->create([
            'user_id' => $req->requested_by,
            'user_type' => 'staff',
            'title' => "Request {$action}",
            'message' => "Your {$req->action_type} request for {$req->target_table} has been {$action}.",
            'type' => $action === 'approved' ? 'success' : 'error',
            'related_id' => $req->id,
            'related_type' => 'pending_request',
            'created_at' => now(),
        ]);
    }
}
