# Real Estate Management System

A comprehensive web-based real estate management system built with PHP and MySQL. This system allows administrators, agents, and clients to manage properties, offers, viewings, and transactions efficiently.

## 🏠 Features

### Admin Features
- **Dashboard**: Overview of properties, clients, agents, offers, and transactions
- **Property Management**: Add, edit, delete, and view property listings with image uploads
- **Agent Management**: Manage real estate agents with license numbers, contact info, and photos
- **Client Management**: View and manage all clients, including those added by agents
- **Offer Management**: Review, accept, or reject property offers from clients
- **Transaction Management**: Track completed transactions and revenue
- **System Settings**: Configure commission rates, email templates, security settings, and database backups

### Agent Features
- **Dashboard**: View personal statistics, properties, clients, and performance metrics
- **Property Management**: Add and manage property listings
- **Client Management**: Add and manage clients
- **Viewing Management**: Schedule and manage property viewings
- **Offer Tracking**: View offers on their properties
- **Commission Tracking**: View earnings and commission calculations
- **Password Management**: Change password securely

### Client Features
- **Property Browsing**: Browse available properties with filters
- **Property Details**: View detailed property information
- **Offer Submission**: Submit offers on properties with financing details
- **Viewing Scheduling**: Schedule property viewings with agents
- **Dashboard**: Track offers, viewings, and transactions
- **Account Management**: Sign up and manage account

## 🚀 Getting Started

### Prerequisites

- **XAMPP** (or similar PHP/MySQL environment)
  - PHP 7.4 or higher
  - MySQL 5.7 or higher (or MariaDB)
  - Apache Web Server
- **Web Browser** (Chrome, Firefox, Safari, or Edge)

### Installation

1. **Clone or Download the Repository**
   ```bash
   git clone https://github.com/yourusername/RealEstateProject.git
   cd RealEstateProject
   ```

2. **Set Up XAMPP**
   - Start Apache and MySQL from XAMPP Control Panel
   - Ensure MySQL is running on port 3306 (default)

3. **Create the Database**
   - Open phpMyAdmin (http://localhost/phpmyadmin)
   - Import the `realestatedb.sql` file to create the database and tables
   - Or run the SQL file directly:
     ```sql
     mysql -u root -p < realestatedb.sql
     ```

4. **Configure Database Connection**
   - Open `config.php`
   - Update database credentials if needed:
     ```php
     define('DB_HOST', 'localhost');
     define('DB_NAME', 'realestate_db');
     define('DB_USER', 'root');
     define('DB_PASS', ''); // Set your MySQL password if required
     ```

5. **Set Up File Permissions**
   - Ensure the `uploads/` directory is writable:
     ```bash
     chmod 755 uploads/
     ```

6. **Access the Application**
   - Open your browser and navigate to:
     ```
     http://localhost/RealEstateProject/
     ```

### Default Login Credentials

**Admin:**
- Username: `admin`
- Password: `admin123`

**Note**: After first login, change the admin password for security.

## 📁 Project Structure

```
RealEstateProject/
├── config.php                 # Database and session configuration
├── functions.php               # Core application functions
├── realestatedb.sql           # Database schema
├── index.php                  # Landing page with client signup
├── login.php                  # Login page for all user types
├── logout.php                 # Logout handler
│
├── Admin Files/
│   ├── admin_dashboard.php    # Admin dashboard
│   ├── manage_properties.php   # Property management
│   ├── manage_agents.php      # Agent management
│   ├── manage_clients.php     # Client management
│   ├── manage_offers.php      # Offer management
│   ├── manage_transactions.php # Transaction management
│   └── system_settings.php    # System configuration
│
├── Agent Files/
│   ├── agent_dashboard.php    # Agent dashboard
│   └── agent_change_password.php # Password change
│
├── Client Files/
│   ├── client_dashboard.php   # Client dashboard
│   ├── properties.php         # Browse properties
│   ├── property_details.php   # Property details page
│   ├── submit_offer.php       # Submit offer form
│   ├── schedule_viewing.php   # Schedule viewing form
│   ├── contact_agent.php      # Contact agent form
│   ├── my_offer.php           # View client's offers
│   └── my_viewings.php        # View client's viewings
│
├── Utility Files/
│   ├── api.php                # RESTful API endpoints
│   ├── signup.php             # Client registration
│   ├── sync_agents_to_users.php # Sync agents to user accounts
│   ├── fix_agent_passwords.php  # Fix agent passwords
│   └── test_*.php             # Diagnostic scripts
│
└── uploads/                   # Property and agent images
```

## 🗄️ Database Schema

The system uses MySQL with the following main tables:

- **users**: User accounts for all roles (admin, agent, client)
- **admin**: Administrator accounts
- **agent**: Real estate agent information
- **client**: Client information
- **property**: Property listings
- **property_offers**: Offers submitted by clients
- **property_viewings**: Scheduled property viewings
- **transaction**: Completed transactions
- **system_settings**: System configuration

See `realestatedb.sql` for the complete schema.

## 💰 Currency

All currency values are displayed in **UGX (Ugandan Shillings)** using the `formatCurrency()` function.

## 🔐 Security Features

- Password hashing using PHP's `password_hash()` and `password_verify()`
- Session management with timeout
- SQL injection prevention using prepared statements
- Input sanitization for all user inputs
- File upload validation (type and size)
- Role-based access control

## 🛠️ Configuration

### System Settings

Access system settings as admin to configure:
- Company name and default commission rate
- System currency (default: UGX)
- Date format
- Commission rates by property type
- Email templates
- Security settings (session timeout, login attempts, password expiry)
- Database backup and restore

### Commission Rates

Default commission rates:
- **Residential**: 3.0% (Minimum: UGX 5,000)
- **Commercial**: 4.5% (Minimum: UGX 10,000)
- **Luxury Properties**: 2.5% (Minimum: UGX 25,000)

These can be customized in System Settings.

## 📧 Email Notifications

The system includes email template functionality for:
- Offer notifications to agents
- Viewing confirmations
- Transaction updates

**Note**: Email sending requires proper SMTP configuration in production.

## 🔧 Troubleshooting

### Database Connection Issues

1. **"Access denied" error**:
   - Check MySQL username and password in `config.php`
   - Verify MySQL is running in XAMPP Control Panel
   - Run `test_db_connection.php` to diagnose

2. **"Unknown database" error**:
   - Import `realestatedb.sql` into MySQL
   - Verify database name in `config.php` matches

3. **Connection refused**:
   - Ensure MySQL service is running
   - Check if MySQL is on a different port

### Agent Login Issues

- Run `sync_agents_to_users.php` to sync agents to user accounts
- Run `fix_agent_passwords.php` to set default passwords
- Check `test_agent_login.php` to verify agent credentials

### File Upload Issues

- Ensure `uploads/` directory exists and is writable
- Check file size limits in PHP configuration
- Verify file types are allowed (JPEG, PNG, GIF, WebP)

## 🧪 Testing

Diagnostic scripts are available:
- `test_db_connection.php` - Test database connectivity
- `test_db_password.php` - Test database password configuration
- `test_agent_login.php` - List agents and their login credentials
- `check_transactions.php` - Check transaction status

## 📝 API Endpoints

The system includes RESTful API endpoints in `api.php`:

- `POST /api.php?action=login` - User login
- `GET /api.php?action=dashboard` - Get dashboard data
- `GET /api.php?action=properties` - List properties
- `GET /api.php?action=offers` - List offers
- `POST /api.php?action=add_property` - Add property
- `DELETE /api.php?action=delete_property` - Delete property

See `api.php` for complete API documentation.

## 🤝 Contributing

1. Fork the repository
2. Create a feature branch (`git checkout -b feature/AmazingFeature`)
3. Commit your changes (`git commit -m 'Add some AmazingFeature'`)
4. Push to the branch (`git push origin feature/AmazingFeature`)
5. Open a Pull Request

## 📄 License

This project is licensed under the MIT License - see the LICENSE file for details.

## 👥 Authors

- **Your Name** - *Initial work*

## 🙏 Acknowledgments

- Bootstrap for UI components
- Font Awesome for icons
- XAMPP for local development environment

## 📞 Support

For issues and questions:
- Open an issue on GitHub
- Check the troubleshooting section above
- Review the diagnostic scripts in the project

## 🔄 Version History

- **v1.0.0** (Current)
  - Initial release
  - Full CRUD operations for properties, agents, and clients
  - Offer and transaction management
  - System settings and configuration
  - Multi-role dashboard support

---

**Made with ❤️ for Real Estate Management**

