VESA Online Voting System
A secure, full-stack web application designed to digitize the executive election process for the Vocational Education Students' Association (VESA) at the University of Nigeria, Nsukka.

🚀 Overview
This system was developed to replace manual paper balloting with a secure digital alternative. It features a robust voter verification process, real-time vote collation, and a professional reporting dashboard for electoral committee members.

🛠️ Tech Stack
Backend: PHP 8.x (using PDO for secure database interactions)

Database: MySQL

Frontend: HTML5, CSS3, JavaScript

Security: Password hashing (Bcrypt), Session Management, and Device Fingerprinting.

✨ Key Features
Secure Registration: Only students on the pre-approved "Eligible List" can register and create accounts.

One-Man, One-Vote: Database logic prevents users from voting more than once by utilizing boolean flags and session tracking.

Security Logs: Tracks IP addresses and browser signatures to detect and block suspicious multi-account activity on single devices.

Dynamic Results: An admin panel that sorts candidates by a custom hierarchy (President, Vice President, etc.) rather than simple alphabetical order.

Professional Reporting: A "Print Results" module optimized with CSS @media print for generating official physical records.

📂 Project Structure
/admin.php - Secure dashboard for election monitoring.

/vote.php - The main voting interface with security checks.

/print_winnings.php - Generates the official final election report.

/db_connect.php - Centralized database connection using PDO.

/success.php - Post-vote confirmation page.

🛡️ Security Implementation
To protect the integrity of the election, I implemented:

Prepared Statements: Every SQL query uses placeholders to prevent SQL Injection attacks.

Password Hashing: Utilizing password_hash() so plain-text credentials are never stored.

Authentication Guard: A centralized session check at the top of every restricted page to redirect unauthorized users.# VESA-ONLINE-VOTING-WEBSITE
