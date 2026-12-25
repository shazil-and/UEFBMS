-- For an isolated test database immediately after schema.sql and demo.sql.
INSERT INTO users(full_name,email,password_hash,role,department)
SELECT 'Second Tester','second@campus.edu',password_hash,role,department
FROM users WHERE email='requester@campus.edu';
