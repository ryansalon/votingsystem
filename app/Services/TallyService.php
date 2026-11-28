<?php

namespace App\Services;

use App\Models\Ballot;
use App\Models\Election;
use App\Models\Position;
use App\Models\Student;
use Illuminate\Support\Facades\DB;

class TallyService
{
    /**
     * Compute vote tally, term-eligible active turnout, non-zero winners,
     * and anonymized recent ballot timestamps for an election.
     *
     * @return array<string, mixed>
     */
    public function getElectionTally(int $electionId): array
    {
        $empty = [
            'election' => null,
            'total_votes' => 0,
            'eligible_students' => 0,
            'voter_turnout' => 0.0,
            'vote_tally' => [],
            'winners' => [],
            'recent_votes' => [],
        ];

        if ($electionId <= 0) {
            return $empty;
        }

        $election = Election::query()->find($electionId);
        if (!$election) {
            return $empty;
        }

        $totalVotes = (int)Ballot::query()
            ->where('election_id', $electionId)
            ->distinct()
            ->count('ballot_id');

        $eligibleStudents = (int)Student::query()
            ->where('status', 'active')
            ->where('school_year', $election->school_year)
            ->where('semester', $election->semester)
            ->count();

        $voterTurnout = $eligibleStudents > 0
            ? round(($totalVotes / $eligibleStudents) * 100, 2)
            : 0.0;

        $rows = DB::table('candidate as c')
            ->join('positions as p', 'c.position_id', '=', 'p.position_id')
            ->leftJoin('student as s', 'c.student_id', '=', 's.student_id')
            ->leftJoin('party as pt', 'c.party_id', '=', 'pt.party_id')
            ->leftJoin('vote as v', function ($join) use ($electionId) {
                $join->on('c.candidate_id', '=', 'v.candidate_id')
                    ->whereIn('v.ballot_id', function ($sub) use ($electionId) {
                        $sub->select('ballot_id')->from('ballot')->where('election_id', $electionId);
                    });
            })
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
                'pt.party_name',
                'pt.acronym',
                'c.photo_url',
                DB::raw('COUNT(v.vote_id) as vote_count'),
            ])
            ->get();

        $voteTally = [];
        foreach ($rows as $row) {
            $pid = (int)$row->position_id;
            if (!isset($voteTally[$pid])) {
                $voteTally[$pid] = [
                    'position_id' => $pid,
                    'position_name' => $row->position_name,
                    'priority' => Position::priority((string)$row->position_name),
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

            $voteTally[$pid]['candidates'][] = [
                'candidate_id' => (int)$row->candidate_id,
                'candidate_name' => $candName !== '' ? $candName : 'Unknown Candidate',
                'year_level' => $row->year_level,
                'program_name' => $row->program_name,
                'party_name' => $row->party_name,
                'acronym' => $row->acronym,
                'photo_url' => asset($photoClean),
                'vote_count' => $vc,
                'percentage' => 0.0,
            ];
            $voteTally[$pid]['total_votes'] += $vc;
        }

        uasort($voteTally, static function (array $a, array $b): int {
            if ($a['priority'] !== $b['priority']) {
                return $a['priority'] <=> $b['priority'];
            }
            return strcasecmp($a['position_name'], $b['position_name']);
        });

        $winners = [];
        foreach ($voteTally as $pid => $pdata) {
            usort($voteTally[$pid]['candidates'], static function (array $a, array $b): int {
                if ($a['vote_count'] !== $b['vote_count']) {
                    return $b['vote_count'] <=> $a['vote_count'];
                }
                return strcasecmp($a['candidate_name'], $b['candidate_name']);
            });

            $posTotal = $pdata['total_votes'];
            $maxVotes = 0;
            foreach ($voteTally[$pid]['candidates'] as $idx => $c) {
                $voteTally[$pid]['candidates'][$idx]['percentage'] = $posTotal > 0
                    ? round(($c['vote_count'] / $posTotal) * 100, 2)
                    : 0.0;
                if ($c['vote_count'] > $maxVotes) {
                    $maxVotes = $c['vote_count'];
                }
            }

            if ($maxVotes > 0) {
                $top = array_values(array_filter(
                    $voteTally[$pid]['candidates'],
                    static fn (array $c): bool => $c['vote_count'] === $maxVotes
                ));
                $voteTally[$pid]['is_draw'] = count($top) > 1;
                $winners[$pid] = [
                    'position_name' => $pdata['position_name'],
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
            'election' => $election,
            'total_votes' => $totalVotes,
            'eligible_students' => $eligibleStudents,
            'voter_turnout' => $voterTurnout,
            'vote_tally' => $voteTally,
            'winners' => $winners,
            'recent_votes' => $recentVotes,
        ];
    }
}
