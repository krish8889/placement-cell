CREATE DATABASE IF NOT EXISTS placement_management
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE placement_management;

CREATE TABLE IF NOT EXISTS companies (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(160) NOT NULL,
  email VARCHAR(190) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  phone VARCHAR(30) NULL,
  website VARCHAR(190) NULL,
  status ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS admins (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  email VARCHAR(190) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

INSERT INTO admins (name, email, password_hash)
VALUES ('Placement Cell Admin', 'admin@placement.local', '$2y$10$H87vJ5NRVaaLeA07XugLHuHIOGZRpl3IOYh6pwzWyVBAtqeudSXWe')
ON DUPLICATE KEY UPDATE email = VALUES(email);

CREATE TABLE IF NOT EXISTS students (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  email VARCHAR(190) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  phone VARCHAR(30) NULL,
  branch VARCHAR(120) NULL,
  skills TEXT NULL,
  summary TEXT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS jobs (
  id VARCHAR(80) PRIMARY KEY,
  company_id INT UNSIGNED NULL,
  company VARCHAR(120) NOT NULL,
  role VARCHAR(160) NOT NULL,
  salary VARCHAR(80) NULL,
  location VARCHAR(180) NULL,
  eligibility TEXT NULL,
  skills TEXT NULL,
  apply_deadline DATE NULL,
  description TEXT NULL,
  status ENUM('open', 'closed') NOT NULL DEFAULT 'open',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS applications (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  student_id INT UNSIGNED NOT NULL,
  job_id VARCHAR(80) NOT NULL,
  status VARCHAR(40) NOT NULL DEFAULT 'Applied',
  applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY unique_student_job (student_id, job_id),
  CONSTRAINT fk_applications_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
  CONSTRAINT fk_applications_job FOREIGN KEY (job_id) REFERENCES jobs(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS contact_messages (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  email VARCHAR(190) NOT NULL,
  message TEXT NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

INSERT INTO jobs (id, company, role, salary, location) VALUES
('tcs-software-developer', 'TCS', 'Software Developer', '₹7.2 LPA', 'Multiple locations across India'),
('infosys-system-engineer', 'Infosys', 'System Engineer', '₹6.5 LPA', 'Bengaluru, Pune, Mysuru, Hyderabad'),
('accenture-associate-software-engineer', 'Accenture', 'Associate Software Engineer', '₹7.0 LPA', 'Multiple metro cities in India'),
('capgemini-java-developer', 'Capgemini', 'Java Developer', '₹6.8 LPA', 'Pune, Mumbai, Hyderabad, Bengaluru'),
('cognizant-full-stack-developer', 'Cognizant', 'Full Stack Developer', '₹6.2 LPA', 'Chennai, Bengaluru, Hyderabad, Kochi'),
('wipro-project-engineer', 'Wipro', 'Project Engineer', '₹6.0 LPA', 'Bengaluru, Hyderabad, Chennai, Pune'),
('indigo-cabin-crew-executive', 'IndiGo', 'Cabin Crew Executive', '₹5.5 LPA', 'Mumbai, Delhi, Bengaluru, Hyderabad'),
('air-india-flight-operations-associate', 'Air India', 'Flight Operations Associate', '₹6.0 LPA', 'Delhi, Mumbai, Bengaluru'),
('spicejet-airport-operations-executive', 'SpiceJet', 'Airport Operations Executive', '₹4.8 LPA', 'Delhi, Mumbai, Chennai, Kolkata'),
('vistara-customer-experience-associate', 'Vistara', 'Customer Experience Associate', '₹5.2 LPA', 'Mumbai, Delhi, Bengaluru'),
('akasa-air-guest-services-executive', 'Akasa Air', 'Guest Services Executive', '₹4.6 LPA', 'Mumbai, Bengaluru, Delhi, Pune'),
('reliance-retail-store-operations-manager', 'Reliance Retail', 'Store Operations Manager', '₹6.2 LPA', 'Mumbai, Pune, Bengaluru, Hyderabad'),
('amazon-ecommerce-business-analyst', 'Amazon', 'E-commerce Business Analyst', '₹8.5 LPA', 'Bengaluru, Hyderabad, Chennai'),
('flipkart-category-management-associate', 'Flipkart', 'Category Management Associate', '₹7.5 LPA', 'Bengaluru, Mumbai, Delhi'),
('tata-consumer-brand-management-executive', 'Tata Consumer Products', 'Brand Management Executive', '₹7.0 LPA', 'Mumbai, Bengaluru, Delhi, Kolkata'),
('netflix-content-operations-associate', 'Netflix', 'Content Operations Associate', '₹8.0 LPA', 'Mumbai, Bengaluru'),
('saregama-creative-content-coordinator', 'Saregama', 'Creative Content Coordinator', '₹5.8 LPA', 'Mumbai, Bengaluru'),
('apollo-hospitals-healthcare-administrator', 'Apollo Hospitals', 'Healthcare Administrator', '₹5.5 LPA', 'Chennai, Hyderabad, Bengaluru, Delhi'),
('dr-reddys-pharma-business-associate', 'Dr. Reddy''s Laboratories', 'Pharma Business Associate', '₹6.8 LPA', 'Hyderabad, Mumbai, Bengaluru'),
('sun-pharma-quality-assurance-associate', 'Sun Pharma', 'Quality Assurance Associate', '₹6.4 LPA', 'Mumbai, Vadodara, Bengaluru'),
('cipla-medical-marketing-associate', 'Cipla', 'Medical Marketing Associate', '₹6.6 LPA', 'Mumbai, Bengaluru, Delhi, Pune')
ON DUPLICATE KEY UPDATE company = VALUES(company), role = VALUES(role), salary = VALUES(salary), location = VALUES(location);
