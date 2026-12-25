CREATE TABLE notifications (
 user_id INT NOT NULL, history_id INT NOT NULL,
 recipient_role VARCHAR(40) NOT NULL, read_at DATETIME NULL,
 PRIMARY KEY(user_id,history_id),
 INDEX(user_id,recipient_role,read_at,history_id),
 FOREIGN KEY(user_id) REFERENCES users(user_id),
 FOREIGN KEY(history_id) REFERENCES approval_history(history_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
