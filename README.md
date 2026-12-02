# PondoLink – Online Paluwagan Management System

A web-based Online Paluwagan Management System designed to simplify and organize the management of paluwagan groups, member contributions, payment verification, and payout schedules.

PondoLink aims to provide a more organized and accessible alternative to manually managing paluwagan transactions using spreadsheets and traditional recordkeeping.

## About the Project

PondoLink is an academic capstone project developed as part of the Bachelor of Science in Information Technology program.

The system provides separate interfaces for administrators and members, allowing administrators to manage paluwagan operations while members can monitor their contributions and payment status.

## Technologies Used

| Category | Technology |
|---|---|
| Frontend | HTML, CSS, JavaScript |
| Backend | PHP |
| Database | MySQL |
| Database Management | phpMyAdmin |
| Local Development | XAMPP |
| Email Integration | PHPMailer |
| SMTP Service | Brevo |
| Dependency Management | Composer |
| Code Editor | Visual Studio Code |

## Local Development Only

This project is currently available for local installation and testing. It has not been deployed to a public hosting environment due to hosting and infrastructure budget limitations.

## Main Features

### Administrator Features
- Admin registration and authentication
- Member management
- Paluwagan cycle creation and management
- Contribution monitoring
- Payment receipt verification
- Payout scheduling and recipient management
- Payout review and release management
- Overdue contribution monitoring
- Cycle pause and resumption management
- Email functionality

### Member Features
- Member registration and login
- View available paluwagan cycles
- Monitor contribution status
- Submit payment information and receipt proof
- Track payment verification status
- View payout schedules
- Monitor payout information

### System Features
- Automated contribution status monitoring
- Scheduled payout management
- Payment verification workflow
- Database-driven record management
- Email notifications and integration
- Role-based access for administrators and members

## How PondoLink Works

1. **Create a Cycle** – The administrator creates a paluwagan cycle and configures its contribution amount, frequency, and participating members.
2. **Schedule Contributions** – The system generates contribution and payout schedules for the cycle.
3. **Submit Contributions** – Members submit their payment information and supporting receipt.
4. **Verify Payments** – The administrator reviews submitted payment proof and approves or rejects payments.
5. **Manage Payouts** – The administrator reviews payout eligibility and confirms the release of funds to the scheduled recipient.
6. **Monitor Cycle Progress** – The system monitors contributions, payout schedules, and overdue situations.

## 🔐 Security Status

**Note:** Security testing and a comprehensive security review have not yet been completed.

Some security measures have been implemented, but the application has not undergone a full security audit or penetration testing.

I am currently learning, exploring, and improving security practices within the project, including:

- Authentication and authorization
- Input validation and sanitization
- SQL injection prevention
- Cross-Site Request Forgery (CSRF) protection
- Session security
- Password security
- Rate limiting and abuse prevention

**Development Status:** Security improvements and testing are ongoing. The items listed above are areas being reviewed and improved, not a claim that every security measure has been fully implemented or verified.


## Installation and Setup

Follow these steps to run PondoLink locally.

### Prerequisites

- XAMPP
- PHP 8.2 or compatible version
- MySQL
- Composer
- Web browser
- Visual Studio Code (recommended)

### 1. Clone the Repository

```bash
git clone https://github.com/ReapeRCreepeR/Pondolink.git
```

### 2. Move the Project

Place the project folder inside your XAMPP `htdocs` directory.

```text
C:\xampp\htdocs\OnlinePaluwaganSystem
```

### 3. Start XAMPP

Open the XAMPP Control Panel and start:

- Apache
- MySQL

### 4. Create the Database

1. Open phpMyAdmin.
2. Create a database named:

```sql
paluwagan
```

3. Import the project's provided SQL database file into the database.

### 5. Configure Database Connection

Check the database connection configuration file and update the database credentials according to your local MySQL setup.

### 6. Install Dependencies

Open a terminal inside the project directory and run:

```bash
composer install
```

This installs the required PHP dependencies, including PHPMailer.

### 7. Configure Email Integration

Configure the SMTP credentials and settings for email functionality.

PondoLink uses PHPMailer with Brevo SMTP for email integration.

Do not upload actual SMTP credentials or passwords to a public repository.

### 8. Run the Application

Open your browser and visit:

```text
http://localhost/OnlinePaluwaganSystem/
```

## Project Structure

The project contains separate modules for administrator and member operations, along with shared resources.

```text
OnlinePaluwaganSystem/
│
├── admin/
│   ├── contribution-monitoring/
│   ├── payouts/
│   └── ...
│
├── member/
│   └── ...
│
├── includes/
│   └── ...
│
├── uploads-con/
│
├── homepage.php
├── paluwagan.php
├── composer.json
└── ...
```

*Note: This is a simplified overview of the project structure.*

## Limitations

- Payment verification requires administrator review of submitted proof.
- Direct integration with the GCash API is not currently implemented.
- SMS and push notifications are not currently supported.
- An active internet connection is required for hosted deployment.
- Some reporting and analytics capabilities may be expanded in future versions.

## Future Improvements

- Integration with additional payment gateways.
- SMS and push notification support.
- Two-factor authentication.
- Enhanced reporting and analytics.
- Improved user experience and security enhancements.
- Additional automation for administrative operations.

## Project Information

**Project Name:** PondoLink – Online Paluwagan Management System

**Project Type:** Academic Capstone Project

**Program:** Bachelor of Science in Information Technology

**Development Stack:** HTML, CSS, JavaScript, PHP, and MySQL

**Developer:** David Daniel Pereyra

*PondoLink is developed for academic purposes to demonstrate the application of web development, database management, and software engineering concepts in solving a practical recordkeeping and financial coordination problem.*
