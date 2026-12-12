CREATE DATABASE IF NOT EXISTS library;
USE library;

CREATE TABLE books (
    book_id INT AUTO_INCREMENT PRIMARY KEY,
    isbn VARCHAR(20) UNIQUE,
    title VARCHAR(255) NOT NULL,
    author VARCHAR(150) NOT NULL,
    publisher VARCHAR(150),
    publication_year YEAR,
    category VARCHAR(100),
    total_copies INT NOT NULL DEFAULT 10,
    available_copies INT NOT NULL DEFAULT 10,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    date_added TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    CHECK (total_copies >= 10),
    CHECK (available_copies >= 0),
    CHECK (available_copies <= total_copies)
);

INSERT INTO books (
    isbn, title, author, publisher, publication_year,
    category, total_copies, available_copies
) VALUES

('9780000000001', 'Introduction to Computer Science', 'Thomas H. Cormen', 'Campus Press', 2022, 'Science and Technology', 12, 12),
('9780000000002', 'Fundamentals of Information Technology', 'Robert C. Martin', 'Campus Press', 2021, 'Science and Technology', 10, 10),
('9780000000003', 'Principles of Data Science', 'Andrew S. Tanenbaum', 'Campus Press', 2023, 'Science and Technology', 15, 15),
('9780000000004', 'Mathematics for Computing', 'Donald E. Knuth', 'Campus Press', 2020, 'Science and Technology', 10, 10),
('9780000000005', 'Introduction to Cybersecurity', 'Brian W. Kernighan', 'Campus Press', 2024, 'Science and Technology', 12, 12),


('9780000000006', 'Foundations of Education', 'Bjarne Stroustrup', 'Campus Press', 2022, 'Education', 12, 12),
('9780000000007', 'Educational Psychology', 'Joshua Bloch', 'Campus Press', 2021, 'Education', 10, 10),
('9780000000008', 'Teaching Methods and Practice', 'Martin Fowler', 'Campus Press', 2023, 'Education', 15, 15),
('9780000000009', 'Curriculum Development', 'Abraham Silberschatz', 'Campus Press', 2020, 'Education', 10, 10),
('9780000000010', 'Classroom Assessment', 'Stuart Russell', 'Campus Press', 2024, 'Education', 12, 12),


('9780000000011', 'Introduction to Environmental Science', 'Ngũgĩ wa Thiong''o', 'Campus Press', 2022, 'Environment', 12, 12),
('9780000000012', 'Climate Change and Society', 'Chinua Achebe', 'Campus Press', 2021, 'Environment', 10, 10),
('9780000000013', 'Ecology and Conservation', 'Wole Soyinka', 'Campus Press', 2023, 'Environment', 15, 15),
('9780000000014', 'Environmental Impact Assessment', 'Chimamanda Ngozi Adichie', 'Campus Press', 2020, 'Environment', 10, 10),
('9780000000015', 'Natural Resource Management', 'Margaret Ogola', 'Campus Press', 2024, 'Environment', 12, 12),


('9780000000016', 'Introduction to Legal Studies', 'Meja Mwangi', 'Campus Press', 2022, 'Law', 12, 12),
('9780000000017', 'Principles of Criminal Law', 'Grace Ogot', 'Campus Press', 2021, 'Law', 10, 10),
('9780000000018', 'Constitutional Law', 'George Orwell', 'Campus Press', 2023, 'Law', 15, 15),
('9780000000019', 'Contract Law Fundamentals', 'Harper Lee', 'Campus Press', 2020, 'Law', 10, 10),
('9780000000020', 'Introduction to Human Rights Law', 'F. Scott Fitzgerald', 'Campus Press', 2024, 'Law', 12, 12),


('9780000000021', 'Fundamentals of Nursing', 'Stephen Hawking', 'Campus Press', 2022, 'Nursing', 12, 12),
('9780000000022', 'Human Anatomy and Physiology', 'Richard P. Feynman', 'Campus Press', 2021, 'Nursing', 10, 10),
('9780000000023', 'Community Health Nursing', 'Carl Sagan', 'Campus Press', 2023, 'Nursing', 15, 15),
('9780000000024', 'Pharmacology for Nurses', 'Gilbert Strang', 'Campus Press', 2020, 'Nursing', 10, 10),
('9780000000025', 'Clinical Nursing Skills', 'James Stewart', 'Campus Press', 2024, 'Nursing', 12, 12),


('9780000000026', 'Engineering Mathematics', 'Siddhartha Mukherjee', 'Campus Press', 2022, 'Engineering', 12, 12),
('9780000000027', 'Fundamentals of Electrical Engineering', 'Yuval Noah Harari', 'Campus Press', 2021, 'Engineering', 10, 10),
('9780000000028', 'Engineering Mechanics', 'N. Gregory Mankiw', 'Campus Press', 2023, 'Engineering', 15, 15),
('9780000000029', 'Introduction to Civil Engineering', 'Daron Acemoglu', 'Campus Press', 2020, 'Engineering', 10, 10),
('9780000000030', 'Materials Science for Engineers', 'Wangari Maathai', 'Campus Press', 2024, 'Engineering', 12, 12);

CREATE TABLE students (
    student_id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    admission_number VARCHAR(30) NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('student', 'admin') NOT NULL DEFAULT 'student',
    faculty ENUM(
        'Science and Technology',
        'Education',
        'Environment',
        'Law',
        'Nursing',
        'Engineering'
    ) NOT NULL,
    email VARCHAR(255) NOT NULL UNIQUE,
    gender ENUM('Male', 'Female') NOT NULL,
    registration_date DATE NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,

    CHECK (
        (role = 'admin' AND admission_number IS NULL)
        OR (role = 'student' AND admission_number IS NOT NULL)
    )
);

-- Test passwords:
-- Admin (login via email jww.9948@gmail.com): Admin@100
-- Students (login via admission_number): pass123
INSERT INTO students (
    name, admission_number, password_hash, role, faculty, email, gender, registration_date
) VALUES
(
    'System Admin',
    NULL,
    '$2y$10$wT.L7.9x8k4N2m1P6q9R0u3V5w7X9y1Z2a4B6c8D0e2F4g6H8i0J2',
    'admin',
    'Science and Technology',
    'jww.9948@gmail.com',
    'Male',
    '2026-01-01'
),
(
    'Jeff Omondi',
    'EB1/38470/24',
    '$2y$10$kL9mN8oP7qR6sT5uV4wX3yZ2a1B0c9D8e7F6g5H4i3J2k1L0m9N8o',
    'student',
    'Science and Technology',
    'jbb.039@gmail.com',
    'Male',
    '2026-12-10'
),
(
    'Amina Wanjiku',
    'EDU/10234/24',
    '$2y$10$aB1cD2eF3gH4iJ5kL6mN7oP8qR9sT0uV1wX2yZ3a4B5c6D7e8F9g0H',
    'student',
    'Education',
    'amina.wanjiku@example.com',
    'Female',
    '2026-01-15'
),
(
    'Brian Kiptoo',
    'ENG/20567/23',
    '$2y$10$zY9xW8vU7tS6rQ5pO4nM3lK2jI1hG0fE9dC8bA7zY6xW5vU4tS3rQ',
    'student',
    'Engineering',
    'brian.kiptoo@example.com',
    'Male',
    '2026-02-03'
),
(
    'Faith Njeri',
    'LAW/30891/24',
    '$2y$10$qW2eR3tY4uI5oP6aS7dF8gH9jK0lZ1xC2vB3nM4qW5eR6tY7uI8oP',
    'student',
    'Law',
    'faith.njeri@example.com',
    'Female',
    '2026-03-12'
),
(
    'David Mwangi',
    'SCI/41820/22',
    '$2y$10$pO9iU8yT7rE6wQ5lK4jH3gF2dS1aM0nB9vC8xZ7pO6iU5yT4rE3wQ',
    'student',
    'Science and Technology',
    'david.mwangi@example.com',
    'Male',
    '2026-04-08'
),
(
    'Grace Achieng',
    'NUR/52016/23',
    '$2y$10$mN1bV2cX3zL4kJ5hG6fD7sA8pO9iU0yT1rE2wQ3mN4bV5cX6zL7kJ',
    'student',
    'Nursing',
    'grace.achieng@example.com',
    'Female',
    '2026-05-21'
),
(
    'Kevin Mutua',
    'ENV/63109/24',
    '$2y$10$jH9gF8dS7aP6oI5uY4tR3eW2qL1kJ0hG9fD8sA7jH6gF5dS4aP3oI',
    'student',
    'Environment',
    'kevin.mutua@example.com',
    'Male',
    '2026-06-17'
),
(
    'Mary Atieno',
    'EDU/74285/22',
    '$2y$10$fD1sA2pO3iU4yT5rE6wQ7lK8jH9gF0dS1aP2oI3fD4sA5pO6iU7yT',
    'student',
    'Education',
    'mary.atieno@example.com',
    'Female',
    '2026-07-05'
),
(
    'Peter Maina',
    'LAW/85314/23',
    '$2y$10$sA9pO8iU7yT6rE5wQ4lK3jH2gF1dS0aP9oI8uY7sA6pO5iU4yT3rE',
    'student',
    'Law',
    'peter.maina@example.com',
    'Male',
    '2026-08-29'
),
(
    'Lilian Chebet',
    'NUR/96427/24',
    '$2y$10$aP1oI2uY3tR4eW5qL6kJ7hG8fD9sA0pO1iU2yT3aP4oI5uY6tR7eW',
    'student',
    'Nursing',
    'lilian.chebet@example.com',
    'Female',
    '2026-09-14'
);
ALTER TABLE students
ADD COLUMN pass_set TINYINT(1) NOT NULL DEFAULT 0 AFTER password_hash;


UPDATE students SET pass_set = 1 WHERE role = 'admin';

CREATE TABLE borrow_records (
    loan_id INT AUTO_INCREMENT PRIMARY KEY,
    student_id INT NOT NULL,
    book_id INT NOT NULL,
    borrowed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    due_date TIMESTAMP NULL,
    returned_at TIMESTAMP NULL,
    status ENUM('borrowed', 'returned') NOT NULL DEFAULT 'borrowed',

    FOREIGN KEY (student_id) REFERENCES students(student_id),
    FOREIGN KEY (book_id) REFERENCES books(book_id)
);