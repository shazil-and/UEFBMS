ALTER TABLE event_requests
  ADD COLUMN blocked_by INT NULL,
  ADD FOREIGN KEY (blocked_by) REFERENCES event_requests(request_id);

-- Link legacy automatic rejections only to the coordinator decision that
-- immediately preceded them for this facility and matches the current revision.
UPDATE event_requests loser
JOIN approval_history h ON h.request_id=loser.request_id AND h.revision=loser.revision
JOIN approval_history a ON a.actor_id=h.actor_id AND a.action='Approve proposal'
  AND a.history_id<h.history_id
JOIN event_requests winner ON winner.request_id=a.request_id AND winner.revision=a.revision
  AND winner.facility_id=loser.facility_id AND winner.event_date=loser.event_date
  AND winner.start_time<loser.end_time AND winner.end_time>loser.start_time
SET loser.blocked_by=winner.request_id
WHERE loser.status='Rejected' AND h.action='Automatic rejection'
  AND winner.status IN ('Awaiting Facility Approval','Approved')
  AND NOT EXISTS (SELECT 1 FROM approval_history later
    WHERE later.request_id=loser.request_id AND later.history_id>h.history_id)
  AND NOT EXISTS (SELECT 1 FROM approval_history intervening
    WHERE intervening.actor_id=h.actor_id AND intervening.history_id>a.history_id
    AND intervening.history_id<h.history_id AND intervening.action<>'Automatic rejection');
