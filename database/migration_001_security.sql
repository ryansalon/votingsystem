-- ============================================================
-- Migration 001: Security & integrity hardening
-- Run in phpMyAdmin or: mysql -u root votingsystem < this_file
-- ============================================================

-- 1. Duplicate-vote safety net at the DB level.
--    Application logic already prevents double voting; this makes it
--    impossible even if a future code path forgets the check.
--    (Fails if real duplicates exist - resolve them first.)

ALTER TABLE ballot
  ADD CONSTRAINT uq_ballot_election_student
  UNIQUE KEY (election_id, student_id);

-- 2. One vote per position per ballot.
ALTER TABLE vote
  ADD CONSTRAINT uq_vote_ballot_position
  UNIQUE KEY (ballot_id, position_id);

-- 3. Speed up the ballot-validation lookup used when casting votes.
ALTER TABLE candidate
  ADD INDEX idx_candidate_validation (election_id, position_id, approved);

-- 4. Tally queries filter by election + approved candidates.
ALTER TABLE vote
  ADD INDEX idx_vote_candidate (candidate_id);

-- 5. Election window lookups (start_at/end_at comparisons).
ALTER TABLE election
  ADD INDEX idx_election_window (start_at, end_at),
  ADD INDEX idx_election_sy_sem (school_year, semester);
