SET NAMES utf8mb4;
CREATE TABLE users (
 user_id INT AUTO_INCREMENT PRIMARY KEY, full_name VARCHAR(160) NOT NULL,
 email VARCHAR(254) NOT NULL UNIQUE, password_hash VARCHAR(255) NOT NULL,
 totp_secret VARCHAR(128) NULL, totp_step BIGINT NOT NULL DEFAULT 0,
 totp_failures INT NOT NULL DEFAULT 0, totp_retry BIGINT NOT NULL DEFAULT 0,
 backup_hashes TEXT NULL, reset_hash CHAR(64) NULL, reset_expires BIGINT NOT NULL DEFAULT 0,
 role ENUM('Requester','Event Coordinator','Facility Manager','Administrator') NOT NULL,
 department VARCHAR(160) NOT NULL, is_active BOOLEAN NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE facilities (
 facility_id INT AUTO_INCREMENT PRIMARY KEY, facility_name VARCHAR(160) NOT NULL,
 capacity INT NOT NULL CHECK(capacity>0), location VARCHAR(160), notes VARCHAR(255),
 is_active BOOLEAN NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE event_requests (
 request_id INT AUTO_INCREMENT PRIMARY KEY, requester_id INT NOT NULL,
 facility_id INT NOT NULL, title VARCHAR(160) NOT NULL, description TEXT NOT NULL,
 organizer VARCHAR(160) NOT NULL,event_type VARCHAR(80) NOT NULL,contact_email VARCHAR(254) NOT NULL,
 event_date DATE NOT NULL,start_time TIME NOT NULL,end_time TIME NOT NULL,
 expected_attendance INT NOT NULL CHECK(expected_attendance>0),
 status ENUM('Submitted','Under Review','Awaiting Facility Approval','Approved','Rejected','Cancelled') NOT NULL DEFAULT 'Submitted',
 revision INT NOT NULL DEFAULT 1, version INT NOT NULL DEFAULT 1,
 blocked_by INT NULL,
 FOREIGN KEY(blocked_by) REFERENCES event_requests(request_id),
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 FOREIGN KEY(requester_id) REFERENCES users(user_id), FOREIGN KEY(facility_id) REFERENCES facilities(facility_id),
 CHECK(start_time<end_time), INDEX(facility_id,event_date,status,start_time),INDEX(requester_id,status),INDEX(status,event_date,start_time)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE approval_history (
 history_id INT AUTO_INCREMENT PRIMARY KEY,request_id INT NOT NULL,actor_id INT NOT NULL,
 actor_name VARCHAR(160) NOT NULL,actor_role VARCHAR(40) NOT NULL,revision INT NOT NULL,
 action VARCHAR(60) NOT NULL,resulting_status ENUM('Submitted','Under Review','Awaiting Facility Approval','Approved','Rejected','Cancelled') NOT NULL,
 comment TEXT,occurred_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(request_id) REFERENCES event_requests(request_id),FOREIGN KEY(actor_id) REFERENCES users(user_id),
 INDEX(request_id,occurred_at,history_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE notifications (
 user_id INT NOT NULL, history_id INT NOT NULL,
 recipient_role VARCHAR(40) NOT NULL, read_at DATETIME NULL,
 PRIMARY KEY(user_id,history_id),
 INDEX(user_id,recipient_role,read_at,history_id),
 FOREIGN KEY(user_id) REFERENCES users(user_id),
 FOREIGN KEY(history_id) REFERENCES approval_history(history_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT INTO facilities(facility_name,capacity,notes) VALUES
('Main Auditorium',500,'Large events'),('Seminar Hall A',150,'Medium events'),('Seminar Hall B',100,'Medium events'),
('Computer Lab 1',40,'Computing activities'),('Computer Lab 2',35,'Computing activities'),('Conference Room',30,'Meetings'),('Sports Hall',200,'Sports and indoor events');
