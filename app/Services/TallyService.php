<?php

namespace App\Services;

use App\Models\Ballot;
use App\Models\Election;
use App\Models\Position;
use App\Models\Student;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class TallyService
{
    public static function forgetCache(int $electionId): void
    {
        if ($electionId > 0) {
            $verKey = "tally:ver:{$electionId}";
            Cache::forever($verKey, ((int)Cache::get($verKey, 1)) + 1);
        }
    }

    /**
     * Compute vote tally, term-eligible active turnout, non-zero winners,
     * and anonymized recent ballot timestamps for an election.
     *
     * @param bool $turnoutOnly When true, hides candidate breakdowns & winners (anti-bandwagon mode).
     * @return array<string, mixed>
     */
    public function getElectionTally(int $electionId, bool $turnoutOnly = false): array
    {
        $empty = [
            'election' => null,
            'total_votes' => 0,
            'eligible_students' => 0,
            'voter_turnout' => 0.0,
            'vote_tally' => [],
            'winners' => [],
            'recent_votes' => [],
            'tallies_sealed' => $turnoutOnly,
        ];

        if ($electionId <= 0) {
            return $empty;
        }

        $election = Election::query()->find($electionId);
        if (!$election) {
            return $empty;
        }

        $status = $election->computedStatus();
        $ttl = $status === 'active'
            ? (int)config('voting.tally_cache_active_seconds', 5)
            : (int)config('voting.tally_cache_closed_seconds', 300);

        $ver = (int)Cache::get("tally:ver:{$electionId}", 1);
        $cacheKey = "tally:election:{$electionId}:v{$ver}";

        $compute = function () use ($election, $electionId): array {
            $totalVotes = (int)Ballot::query()
                ->where('election_id', $electionId)
                ->count();

            $activeEligible = (int)Student::query()
                ->where('status', 'active')
                ->where('school_year', $election->school_year)
                ->where('semester', $election->semester)
                ->count();

            $deactivatedParticipants = (int)DB::table('voter_participation as vp')
                ->leftJoin('student as s', 'vp.student_id', '=', 's.student_id')
                ->where('vp.election_id', $electionId)
                ->where(function ($q) use ($election) {
                    $q->whereNull('s.student_id')
                        ->orWhere('s.status', '!=', 'active')
                        ->orWhere('s.school_year', '!=', $election->school_year)
                        ->orWhere('s.semester', '!=', $election->semester);
                })
                ->count();

            $eligibleStudents = max($totalVotes, $activeEligible + $deactivatedParticipants);

            $voterTurnout = $eligibleStudents > 0
                ? min(100.0, round(($totalVotes / $eligibleStudents) * 100, 2))
                : 0.0;

            // Direct indexed join (candidate.election_id scopes votes to this election without subquery)
            $rows = DB::table('candidate as c')
                ->join('positions as p', 'c.position_id', '=', 'p.position_id')
                ->leftJoin('student as s', 'c.student_id', '=', 's.student_id')
                ->leftJoin('party as pt', 'c.party_id', '=', 'pt.party_id')
                ->leftJoin('vote as v', 'c.candidate_id', '=', 'v.candidate_id')
                ->where('c.election_id', $electionId)
                ->where('c.approved', 1)
                ->groupBy(
                    'p.position_id',
                    'p.position_name',
                    'c.candidate_id',
                    's.first_name',
                    's.middle_name',
                    's.last_name',
                    's.year_level',
                    's.program_name',
                    's.institute_name',
                    'pt.party_name',
                    'pt.acronym',
                    'c.photo_url'
                )
                ->select([
                    'p.position_id',
                    'p.position_name',
                    'c.candidate_id',
                    's.first_name',
                    's.middle_name',
                    's.last_name',
                    's.year_level',
                    's.program_name',
                    's.institute_name',
                    'pt.party_name',
                    'pt.acronym',
                    'c.photo_url',
                    DB::raw('COUNT(v.vote_id) as vote_count'),
                ])
                ->get();

            $voteTally = [];
            foreach ($rows as $row) {
                $pid = (int)$row->position_id;
                $basePosName = (string)$row->position_name;
                $instName = trim((string)($row->institute_name ?? ''));
                $isInstituteScoped = in_array(
                    strtolower(trim($basePosName)),
                    BallotService::INSTITUTE_POSITIONS,
                    true
                );

                // Campus-wide races stay keyed by integer position_id; institute races split per institute
                $raceKey = ($isInstituteScoped && $instName !== '')
                    ? $pid . '::' . strtolower($instName)
                    : $pid;
                $displayPosName = ($isInstituteScoped && $instName !== '')
                    ? "{$basePosName} — {$instName}"
                    : $basePosName;

                if (!isset($voteTally[$raceKey])) {
                    $voteTally[$raceKey] = [
                        'position_id' => $pid,
                        'position_name' => $displayPosName,
                        'base_position_name' => $basePosName,
                        'institute_name' => $isInstituteScoped ? $instName : null,
                        'priority' => Position::priority($basePosName),
                        'total_votes' => 0,
                        'is_draw' => false,
                        'candidates' => [],
                    ];
                }

                $mid = trim((string)($row->middle_name ?? ''));
                $candName = trim(($row->first_name ?? '') . ($mid !== '' ? ' ' . $mid : '') . ' ' . ($row->last_name ?? ''));
                $vc = (int)$row->vote_count;

                $photoClean = trim((string)($row->photo_url ?? ''));
                $photoClean = $photoClean !== '' ? ltrim(preg_replace('#^(\.\./)+#', '', $photoClean), '/') : 'uploads/default.png';

                $voteTally[$raceKey]['candidates'][] = [
                    'candidate_id' => (int)$row->candidate_id,
                    'candidate_name' => $candName !== '' ? $candName : 'Unknown Candidate',
                    'year_level' => $row->year_level,
                    'program_name' => $row->program_name,
                    'institute_name' => $instName,
                    'party_name' => $row->party_name,
                    'acronym' => $row->acronym,
                    'photo_url' => asset($photoClean),
                    'vote_count' => $vc,
                    'percentage' => 0.0,
                ];
                $voteTally[$raceKey]['total_votes'] += $vc;
            }

            uasort($voteTally, static function (array $a, array $b): int {
                if ($a['priority'] !== $b['priority']) {
                    return $a['priority'] <=> $b['priority'];
                }
                $baseCmp = strcasecmp((string)($a['base_position_name'] ?? $a['position_name']), (string)($b['base_position_name'] ?? $b['position_name']));
                if ($baseCmp !== 0) {
                    return $baseCmp;
                }
                return strcasecmp((string)($a['institute_name'] ?? ''), (string)($b['institute_name'] ?? ''));
            });

            $winners = [];
            foreach ($voteTally as $raceKey => $pdata) {
                usort($voteTally[$raceKey]['candidates'], static function (array $a, array $b): int {
                    if ($a['vote_count'] !== $b['vote_count']) {
                        return $b['vote_count'] <=> $a['vote_count'];
                    }
                    return strcasecmp($a['candidate_name'], $b['candidate_name']);
                });

                $posTotal = $pdata['total_votes'];
                $maxVotes = 0;
                foreach ($voteTally[$raceKey]['candidates'] as $idx => $c) {
                    $voteTally[$raceKey]['candidates'][$idx]['percentage'] = $posTotal > 0
                        ? round(($c['vote_count'] / $posTotal) * 100, 2)
                        : 0.0;
                    if ($c['vote_count'] > $maxVotes) {
                        $maxVotes = $c['vote_count'];
                    }
                }

                if ($maxVotes > 0) {
                    $top = array_values(array_filter(
                        $voteTally[$raceKey]['candidates'],
                        static fn (array $c): bool => $c['vote_count'] === $maxVotes
                    ));
                    $voteTally[$raceKey]['is_draw'] = count($top) > 1;
                    $winners[$raceKey] = [
                        'position_id' => $pdata['position_id'],
                        'position_name' => $pdata['position_name'],
                        'institute_name' => $pdata['institute_name'],
                        'winners' => $top,
                    ];
                }
            }

            $recentVotes = Ballot::query()
                ->where('election_id', $electionId)
                ->orderByDesc('submitted_at')
                ->limit(10)
                ->get(['submitted_at'])
                ->map(fn (Ballot $b) => ['submitted_at' => $b->submitted_at?->toIso8601String()])
                ->all();

            return [
                'total_votes' => $totalVotes,
                'eligible_students' => $eligibleStudents,
                'voter_turnout' => $voterTurnout,
                'vote_tally' => $voteTally,
                'winners' => $winners,
                'recent_votes' => $recentVotes,
            ];
        };

        $payload = $ttl > 0 ? Cache::remember($cacheKey, $ttl, $compute) : $compute();

        if ($turnoutOnly) {
            return [
                'election' => $election,
                'total_votes' => $payload['total_votes'],
                'eligible_students' => $payload['eligible_students'],
                'voter_turnout' => $payload['voter_turnout'],
                'vote_tally' => [],
                'winners' => [],
                'recent_votes' => [],
                'tallies_sealed' => true,
            ];
        }

        return array_merge(['election' => $election, 'tallies_sealed' => false], $payload);
    }
}
