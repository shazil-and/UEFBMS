-- Public sample accounts for an isolated local demo only.
SET @hash='$2y$10$NmbzejKS8bA3Y/DR9P3Nf.vAzRio8Su0LKdSumoo0df2RnE0zoTOe';
INSERT INTO users(full_name,email,password_hash,role,department) VALUES
('Maya Chen','requester@campus.edu',@hash,'Requester','Engineering'),
('Leo Ortiz','coordinator@campus.edu',@hash,'Event Coordinator','Campus Life'),
('Amara Shah','manager@campus.edu',@hash,'Facility Manager','Facilities'),
('Alex Kim','admin@campus.edu',@hash,'Administrator','IT');
