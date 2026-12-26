INSERT INTO event_requests (requester_id,facility_id,title,description,organizer,event_type,contact_email,event_date,start_time,end_time,expected_attendance,status) VALUES
(1,2,'Robotics design workshop','Build a sensor module and test it in a small team.','Robotics Society','Workshop','requester@campus.edu',date('now','+3 days'),'10:00','12:00',90,'Approved'),
(1,1,'Student research showcase','Final year presentations and posters.','Engineering Society','Conference','requester@campus.edu',date('now','+5 days'),'14:00','17:00',300,'Approved'),
(1,3,'Design critique','Project reviews with visiting designers.','Design Club','Review','requester@campus.edu',date('now','+6 days'),'09:00','10:00',45,'Under Review'),
(1,3,'Introduction to Python','Hands-on programming lab.','Computing Club','Workshop','requester@campus.edu',date('now','+6 days'),'09:00','10:00',30,'Submitted'),
(1,6,'Mentor roundtable','Student mentoring and career advice.','Career Services','Talk','requester@campus.edu',date('now','+9 days'),'15:00','16:00',20,'Awaiting Facility Approval');
INSERT INTO approval_history(request_id,actor_id,actor_name,actor_role,revision,action,resulting_status,comment)
SELECT request_id,1,'Maya Chen','Requester',1,'Submit request','Submitted','' FROM event_requests;
INSERT INTO approval_history(request_id,actor_id,actor_name,actor_role,revision,action,resulting_status,comment)
SELECT request_id,2,'Leo Ortiz','Event Coordinator',1,'Start review','Under Review','' FROM event_requests WHERE request_id IN (1,2,3,5);
INSERT INTO approval_history(request_id,actor_id,actor_name,actor_role,revision,action,resulting_status,comment)
SELECT request_id,2,'Leo Ortiz','Event Coordinator',1,'Approve proposal','Awaiting Facility Approval','Outline and attendance confirmed.' FROM event_requests WHERE request_id IN (1,2,5);
INSERT INTO approval_history(request_id,actor_id,actor_name,actor_role,revision,action,resulting_status,comment)
SELECT request_id,3,'Amara Shah','Facility Manager',1,'Approve allocation','Approved','Room confirmed.' FROM event_requests WHERE request_id IN (1,2);
