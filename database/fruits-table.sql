-- This SQL script creates the `fruits` table used by the demo application and populates it with sample data.

-- Select the database
USE project_database;

-- Drop table if it already exists (useful for re-runs)
DROP TABLE IF EXISTS fruits;

-- Create the table
CREATE TABLE fruits (
    id INT AUTO_INCREMENT PRIMARY KEY,
    fruit_name VARCHAR(100) NOT NULL,
    color VARCHAR(50) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Insert sample fruit data
INSERT INTO fruits (fruit_name, color) VALUES
('Apple', 'red'),
('Strawberry', 'red'),
('Cherry', 'red'),
('Lemon', 'yellow'),
('Banana', 'yellow'),
('Pineapple', 'yellow'),
('Kiwi', 'green'),
('Lime', 'green'),
('Green Grapes', 'green'),
('Blueberry', 'blue'),
('Plum', 'purple'),
('Aronia', 'black');

-- Test query
SELECT * FROM fruits WHERE color = 'green';