# Bulk Order Assignment System - CS-Cart Addon

## Overview
This addon provides a comprehensive bulk order assignment system for CS-Cart, enabling efficient assignment of thousands of orders to couriers daily with intelligent matching, real-time tracking, and robust error handling.

## 1. Database Design

### Tables Structure

#### 1.1 Couriers Table (`?:order_assignment_couriers`)
```sql
CREATE TABLE ?:order_assignment_couriers (
    courier_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT UNSIGNED DEFAULT NULL,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(100),
    phone VARCHAR(20),
    daily_capacity INT UNSIGNED DEFAULT 50,
    current_assigned_count INT UNSIGNED DEFAULT 0,
    status ENUM('A', 'D', 'L') DEFAULT 'A', -- Active, Disabled, Locked
    max_weight_capacity DECIMAL(10,2) DEFAULT 100.00,
    vehicle_type ENUM('BIKE', 'CAR', 'VAN', 'TRUCK') DEFAULT 'BIKE',
    company_id INT UNSIGNED NOT NULL DEFAULT 0,
    created_at INT UNSIGNED NOT NULL,
    updated_at INT UNSIGNED NOT NULL,
    PRIMARY KEY (courier_id),
    INDEX idx_status (status),
    INDEX idx_company (company_id),
    INDEX idx_user (user_id)
);
```

#### 1.2 Courier Serviceable Locations (`?:order_assignment_locations`)
```sql
CREATE TABLE ?:order_assignment_locations (
    location_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    courier_id INT UNSIGNED NOT NULL,
    country_code CHAR(2) NOT NULL DEFAULT 'US',
    state_code VARCHAR(10),
    city VARCHAR(100),
    zipcode VARCHAR(20),
    zone_name VARCHAR(50),
    is_active TINYINT(1) DEFAULT 1,
    created_at INT UNSIGNED NOT NULL,
    PRIMARY KEY (location_id),
    FOREIGN KEY (courier_id) REFERENCES ?:order_assignment_couriers(courier_id) ON DELETE CASCADE,
    INDEX idx_location (country_code, state_code, city),
    INDEX idx_courier (courier_id)
);
```

#### 1.3 Order Assignments (`?:order_assignment_orders`)
```sql
CREATE TABLE ?:order_assignment_orders (
    assignment_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    order_id INT UNSIGNED NOT NULL,
    courier_id INT UNSIGNED NOT NULL,
    assignment_date INT UNSIGNED NOT NULL,
    assignment_batch_id VARCHAR(50),
    status ENUM('P', 'C', 'F', 'X') DEFAULT 'C', -- Pending, Confirmed, Failed, Cancelled
    assigned_by INT UNSIGNED,
    notes TEXT,
    company_id INT UNSIGNED NOT NULL DEFAULT 0,
    created_at INT UNSIGNED NOT NULL,
    updated_at INT UNSIGNED NOT NULL,
    PRIMARY KEY (assignment_id),
    FOREIGN KEY (order_id) REFERENCES ?:orders(order_id) ON DELETE CASCADE,
    FOREIGN KEY (courier_id) REFERENCES ?:order_assignment_couriers(courier_id) ON DELETE CASCADE,
    INDEX idx_order (order_id),
    INDEX idx_courier (courier_id),
    INDEX idx_batch (assignment_batch_id),
    INDEX idx_date (assignment_date),
    INDEX idx_company (company_id)
);
```

#### 1.4 Assignment Logs (`?:order_assignment_logs`)
```sql
CREATE TABLE ?:order_assignment_logs (
    log_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    batch_id VARCHAR(50) NOT NULL,
    order_id INT UNSIGNED,
    courier_id INT UNSIGNED,
    action VARCHAR(50) NOT NULL,
    error_message TEXT,
    error_code VARCHAR(50),
    metadata TEXT,
    company_id INT UNSIGNED NOT NULL DEFAULT 0,
    created_at INT UNSIGNED NOT NULL,
    PRIMARY KEY (log_id),
    INDEX idx_batch (batch_id),
    INDEX idx_order (order_id),
    INDEX idx_action (action),
    INDEX idx_date (created_at)
);
```

### Indexes Explanation

1. **Status Indexes**: `idx_status` on couriers table enables fast filtering of active couriers
2. **Location Indexes**: `idx_location` on locations table supports city/state-based courier matching
3. **Company Indexes**: `idx_company` ensures multi-vendor compatibility
4. **Batch Indexes**: `idx_batch` and `idx_date` optimize assignment history queries
5. **Foreign Key Indexes**: Automatic indexes on foreign key columns for referential integrity

## 2. Bulk Assignment Logic

### Algorithm Overview

The bulk assignment algorithm uses an intelligent matching system with the following steps:

1. **Pre-validation**: Validate all orders exist and aren't already assigned
2. **Batch Processing**: Process orders in configurable batches (default: 100)
3. **Courier Matching**: Find optimal courier based on:
   - Serviceable location match
   - Available capacity (daily_capacity - current_assigned_count)
   - Courier status (Active only)
4. **Atomic Assignment**: Use database transactions and row-level locking
5. **Retry Logic**: Automatic retry for failed assignments (configurable, default: 3 attempts)
6. **Error Handling**: Comprehensive logging and graceful failure handling

### Key Features

#### Intelligent Courier Selection
```php
private function findCourierWithLock(array $orderData)
{
    // Uses SELECT FOR UPDATE to prevent race conditions
    // Prioritizes couriers with highest available capacity
    // Filters by serviceable locations
}
```

#### Race Condition Prevention
- Database transactions ensure atomicity
- Row-level locking (`SELECT ... FOR UPDATE`) prevents concurrent assignments
- Capacity counters updated atomically

#### Batch Processing
- Orders processed in configurable batches (default: 100)
- Prevents memory exhaustion with large datasets
- Allows partial success/failure handling

## 3. API Design

### 3.1 Fetch Unassigned Orders
**GET** `/api/order_assignment/orders`

**Query Parameters:**
- `page` (int): Page number (default: 1)
- `items_per_page` (int): Items per page (default: 50, max: 1000)
- `city` (string): Filter by delivery city
- `state` (string): Filter by delivery state
- `statuses` (string): Comma-separated statuses (default: 'O,P')

**Response:**
```json
{
  "success": true,
  "data": {
    "orders": [
      {
        "order_id": 123,
        "order_date": 1640995200,
        "s_city": "Los Angeles",
        "s_state": "CA",
        "order_value": 150.00,
        "status": "O"
      }
    ],
    "pagination": {
      "page": 1,
      "items_per_page": 50,
      "total_items": 150
    }
  }
}
```

### 3.2 Fetch Available Couriers
**GET** `/api/order_assignment/couriers`

**Query Parameters:**
- `page` (int): Page number (default: 1)
- `items_per_page` (int): Items per page (default: 50, max: 1000)
- `city` (string): Filter by serviceable city

**Response:**
```json
{
  "success": true,
  "data": {
    "couriers": [
      {
        "courier_id": 1,
        "name": "John Doe Courier",
        "available_capacity": 45,
        "vehicle_type": "BIKE",
        "locations": [
          {"city": "Los Angeles", "state_code": "CA"}
        ]
      }
    ],
    "pagination": {
      "page": 1,
      "items_per_page": 50,
      "total_items": 25
    }
  }
}
```

### 3.3 Bulk Assign Orders
**POST** `/api/order_assignment/bulk_assign`

**Request Body:**
```json
{
  "order_ids": [123, 124, 125],
  "courier_id": 1,  // Optional: specific courier
  "notes": "Urgent delivery",  // Optional
  "max_retries": 3,  // Optional
  "batch_size": 100  // Optional
}
```

**Response:**
```json
{
  "success": true,
  "data": {
    "batch_id": "BATCH-20231201120000-abc123",
    "total_orders": 3,
    "assigned_count": 2,
    "failed_count": 1,
    "assignments": [
      {
        "assignment_id": 456,
        "order_id": 123,
        "courier_id": 1,
        "courier_name": "John Doe",
        "status": "CONFIRMED"
      }
    ],
    "failed_orders": [
      {
        "order_id": 125,
        "reason": "No available courier",
        "error_code": "NO_COURIER_AVAILABLE"
      }
    ]
  }
}
```

### 3.4 View Assignment Results
**GET** `/api/order_assignment/assignments/{batch_id}`

**Response:**
```json
{
  "success": true,
  "data": {
    "batch_id": "BATCH-20231201120000-abc123",
    "summary": {
      "total": 100,
      "confirmed": 95,
      "pending": 0,
      "failed": 5
    },
    "assignments": [
      {
        "assignment_id": 456,
        "order_id": 123,
        "courier_name": "John Doe",
        "assignment_date": 1640995200,
        "status": "C"
      }
    ]
  }
}
```

## 4. Performance & Scalability

### Optimization Strategies

#### Bulk Processing
- Orders processed in configurable batches (default: 100)
- Prevents memory exhaustion with large datasets
- Allows partial success/failure handling

#### Database Optimization
- **Indexes**: Strategic indexes on frequently queried columns
- **Transactions**: Atomic operations prevent data corruption
- **Locking**: Row-level locks prevent race conditions
- **Connection Pooling**: Efficient database connection management

#### Race Condition Prevention
```php
// Uses SELECT FOR UPDATE to lock courier records
$courier = $this->db->getRow(
    "SELECT c.courier_id FROM ?:order_assignment_couriers c
     WHERE ... FOR UPDATE"
);
```

#### Pagination & Batching
- API responses paginated (default: 50 items/page, max: 1000)
- Bulk operations batched to prevent timeouts
- Memory-efficient processing

### Scalability Features

#### Horizontal Scaling
- Stateless service design
- Database-level optimizations
- Configurable batch sizes

#### Monitoring & Metrics
- Comprehensive logging system
- Performance metrics tracking
- Error rate monitoring

## 5. Edge Cases

### No Available Couriers
- **Detection**: Query checks for couriers with available capacity
- **Handling**: Failed assignments logged with specific error codes
- **Recovery**: Retry logic attempts reassignment

### Partial Assignment
- **Scenario**: Some orders assigned, others fail
- **Handling**: Returns detailed success/failure breakdown
- **HTTP Status**: 207 (Multi-Status) for partial success

### Courier Capacity Updates
- **During Assignment**: Atomic capacity updates prevent over-assignment
- **Real-time**: Capacity counters updated immediately
- **Validation**: Pre-assignment capacity checks

### Duplicate Assignment Prevention
- **Database Constraints**: Unique order_id in assignments table
- **Validation**: Pre-assignment checks for existing assignments
- **Logging**: Duplicate attempts logged for audit

## 6. Error Cases

### Retry Logic Implementation
```php
private function processRetries(array $retryOrderIds, $batchId, $assignedBy, $maxRetries, array $options = [])
{
    for ($attempt = 1; $attempt <= $maxRetries; $attempt++) {
        // Retry failed assignments
        // Log retry attempts
        // Handle permanent failures
    }
}
```

### Logging & Monitoring
- **Assignment Logs**: All actions logged with timestamps
- **Error Codes**: Standardized error classification
- **Batch Tracking**: Complete audit trail per batch
- **Performance Metrics**: Response times, success rates

### Real-time Improvements
- **WebSocket Notifications**: Real-time assignment updates
- **Queue System**: Asynchronous processing for high volume
- **Caching**: Courier availability caching
- **Load Balancing**: Distributed assignment processing

## 7. Code Implementation

### Key Components

#### Models
- **BaseModel**: Common CRUD operations
- **CourierModel**: Courier management and matching
- **OrderModel**: Order validation and filtering
- **AssignmentModel**: Assignment tracking and logging

#### Services
- **AssignmentService**: Core bulk assignment logic
- **CourierService**: Courier availability management
- **OrderService**: Order processing utilities

#### Controllers
- **ApiOrderAssignmentController**: REST API endpoints
- **OrderAssignmentController**: Admin interface
- **CouriersController**: Courier management

#### Database Schema
- Complete schema in `database/install.sql`
- Sample data for testing
- Proper indexes and constraints

### Installation & Setup

1. **Install Addon**: Copy to `app/addons/order_assignment/`
2. **Database Setup**: Run `database/install.sql`
3. **Configure Settings**: Set capacity limits and auto-assignment
4. **Add Couriers**: Create courier profiles with locations
5. **Test Integration**: Verify with sample orders

### Configuration Options

```xml
<settings>
    <item id="enable_auto_assignment">Y</item>
    <item id="assignment_mode">AUTO</item>
    <item id="max_bulk_size">1000</item>
</settings>
```

This implementation provides a robust, scalable bulk order assignment system capable of handling thousands of orders daily with intelligent courier matching, comprehensive error handling, and real-time monitoring capabilities.

---

# 📚 Complete Tutorial: Order Assignment System

## Table of Contents
- [Quick Start](#quick-start)
- [Installation](#installation)
- [Initial Setup](#initial-setup)
- [Adding Couriers](#adding-couriers)
- [Managing Orders](#managing-orders)
- [Bulk Assignment](#bulk-assignment)
- [Courier Portal](#courier-portal)
- [API Usage](#api-usage)
- [Troubleshooting](#troubleshooting)
- [Best Practices](#best-practices)

## Quick Start

### Prerequisites
- CS-Cart 4.16.1 or higher
- PHP 7.4 or higher
- MySQL 5.7 or higher
- Admin access to CS-Cart backend

### 5-Minute Setup
1. **Install the addon** via CS-Cart admin panel
2. **Add sample couriers** with their service areas
3. **Configure settings** (optional)
4. **Start assigning orders** to couriers

## Installation

### Method 1: Via CS-Cart Admin Panel (Recommended)

1. **Download the addon package** (`order_assignment.zip`)
2. **Log in to your CS-Cart admin panel**
3. **Navigate to**: `Administration → Add-ons → Manage add-ons`
4. **Click**: `+ Add add-on` button
5. **Upload the ZIP file** and click `Upload & install`
6. **Activate the addon** by clicking the status toggle

### Method 2: Manual Installation

1. **Extract the addon files** to your CS-Cart installation:
   ```bash
   unzip order_assignment.zip
   cp -r order_assignment /path/to/cscart/app/addons/
   ```

2. **Copy language files**:
   ```bash
   cp -r order_assignment/var/langs/en/addons/order_assignment.po /path/to/cscart/var/langs/en/addons/
   ```

3. **Copy template files**:
   ```bash
   cp -r order_assignment/design/backend/templates/addons/order_assignment /path/to/cscart/design/backend/templates/addons/
   cp -r order_assignment/design/themes/responsive/templates/addons/order_assignment /path/to/cscart/design/themes/responsive/templates/addons/
   ```

4. **Copy CSS files**:
   ```bash
   cp -r order_assignment/design/backend/css/addons/order_assignment /path/to/cscart/design/backend/css/addons/
   ```

5. **Activate via admin panel** or database:
   ```sql
   UPDATE cscart_addons SET status = 'A' WHERE addon = 'order_assignment';
   ```

### Post-Installation Steps

1. **Clear cache**: `Administration → Storage → Clear cache`
2. **Check database tables**: The addon will automatically create required tables
3. **Verify permissions**: Ensure admin users have access to order management

## Initial Setup

### 1. Access the Addon

After installation, you'll see new menu items in your admin panel:

- **Orders → Order Assignment** (main interface)
- **Orders → Couriers** (courier management)

### 2. Configure Addon Settings

Navigate to: `Administration → Add-ons → Order Assignment System`

**Available Settings:**
- **Enable Auto Assignment**: Automatically assign orders when placed
- **Assignment Mode**: Choose between automatic or manual assignment
- **Max Bulk Size**: Maximum orders to process in one batch (default: 1000)

### 3. Verify Database Setup

The addon creates these tables automatically:
- `cscart_order_assignment_couriers` - Courier information
- `cscart_order_assignment_locations` - Serviceable areas
- `cscart_order_assignment_orders` - Order assignments
- `cscart_order_assignment_logs` - Activity logs

## Adding Couriers

### Step 1: Access Courier Management

1. Go to **Orders → Couriers** in your admin panel
2. Click **"Add Courier"** button

### Step 2: Create Courier Profile

**Basic Information:**
- **Name**: Full name of the courier (e.g., "John Smith")
- **Email**: Contact email for notifications
- **Phone**: Mobile number for coordination
- **Vehicle Type**: Bike, Car, Van, or Truck

**Capacity Settings:**
- **Daily Capacity**: Maximum orders per day (default: 50)
- **Max Weight**: Maximum weight capacity in kg (optional)

**Service Areas:**
- **Cities**: Cities where the courier can deliver
- **States**: State/region coverage
- **Status**: Active/Inactive/On Leave

### Step 3: Add Serviceable Locations

For each courier, define their delivery areas:

1. In the courier edit form, find **"Serviceable Locations"** section
2. Click **"Add Location"**
3. Enter:
   - **City**: Delivery city (e.g., "New York")
   - **State**: State code (e.g., "NY")
   - **ZIP Code**: Specific postal codes (optional)

### Example Courier Setup

```
Name: Rajesh Kumar
Email: rajesh@example.com
Phone: +1-555-0123
Vehicle: Bike
Daily Capacity: 25
Locations:
  - City: New York, State: NY
  - City: Brooklyn, State: NY
```

## Managing Orders

### Accessing Order Assignment

1. Go to **Orders → Order Assignment** in admin panel
2. View **"Unassigned Orders"** table

### Order List Features

**Available Filters:**
- **City**: Filter by delivery city
- **State**: Filter by delivery state
- **Status**: Order status (Open, Pending, etc.)

**Order Information Displayed:**
- Order ID and link to order details
- Customer name
- Shipping address
- Order value
- Order date and status

### Individual Order Assignment

1. **Select an order** from the unassigned orders list
2. **Click "Assign"** in the actions column
3. **Choose a courier** from the dropdown (or select "Auto Assign")
4. **Add notes** (optional)
5. **Click "Assign"** to confirm

### Bulk Order Assignment

1. **Select multiple orders** using checkboxes
2. **Click "Assign Selected Orders"** button
3. **Choose assignment method**:
   - **Auto Assign**: System selects best courier
   - **Specific Courier**: Choose one courier for all orders
4. **Add notes** for the batch
5. **Click "Assign"** to process

## Bulk Assignment

### Understanding Bulk Assignment

Bulk assignment allows you to assign multiple orders simultaneously with intelligent courier matching.

### Step-by-Step Process

1. **Select Orders**: Check boxes next to orders you want to assign
2. **Open Assignment Modal**: Click "Assign Selected Orders"
3. **Choose Assignment Method**:
   - **Auto Assign**: System finds best courier for each order
   - **Manual Selection**: Pick one courier for all selected orders

4. **Review Selection**: System shows:
   - Number of orders selected
   - Available couriers
   - Capacity information

5. **Add Notes**: Optional notes for the assignment batch
6. **Execute Assignment**: Click "Assign" to process

### Assignment Results

After processing, you'll see:
- **Success Count**: Orders successfully assigned
- **Failure Count**: Orders that couldn't be assigned
- **Batch ID**: Reference number for tracking
- **Detailed Results**: Individual order status

### Batch Tracking

1. Go to **Orders → Order Assignment → Assignment History**
2. View recent batches with summary statistics
3. Click **"View Details"** for complete batch information

## Courier Portal

### Accessing Courier Portal

Couriers access their assignments via the storefront:

**URL**: `yourstore.com/courier-portal/`

### Courier Login

Couriers need a user account in your CS-Cart store:
1. Create user accounts for couriers
2. Assign them to the "Courier" user group (create if needed)
3. Couriers log in via standard login page

### Viewing Assignments

**Courier Dashboard Shows:**
- **Today's Deliveries**: Current assignments
- **Order Details**: Customer info, addresses, order values
- **Delivery Status**: Current status of each order
- **Contact Information**: Customer phone numbers

### Updating Delivery Status

Couriers can update order status through the portal:
1. View assigned orders
2. Click on order to see details
3. Update status (Picked Up, Delivered, etc.)
4. Add delivery notes if needed

## API Usage

### Authentication

All API requests require authentication:
```bash
# Include in headers
X-Auth-Token: your_api_token
Content-Type: application/json
```

### Fetch Unassigned Orders

```bash
GET /api/order_assignment/orders?page=1&items_per_page=50&city=New%20York
```

**Response:**
```json
{
  "success": true,
  "data": {
    "orders": [
      {
        "order_id": 123,
        "order_date": 1640995200,
        "s_city": "New York",
        "s_state": "NY",
        "order_value": 150.00,
        "status": "O"
      }
    ],
    "pagination": {
      "page": 1,
      "items_per_page": 50,
      "total_items": 150
    }
  }
}
```

### Bulk Assign Orders

```bash
POST /api/order_assignment/bulk_assign
Content-Type: application/json

{
  "order_ids": [123, 124, 125],
  "courier_id": 1,
  "notes": "Urgent delivery requested",
  "max_retries": 3,
  "batch_size": 100
}
```

**Response:**
```json
{
  "success": true,
  "data": {
    "batch_id": "BATCH-20231201120000-abc123",
    "total_orders": 3,
    "assigned_count": 2,
    "failed_count": 1,
    "assignments": [
      {
        "assignment_id": 456,
        "order_id": 123,
        "courier_name": "John Doe",
        "status": "CONFIRMED"
      }
    ]
  }
}
```

### Get Assignment Results

```bash
GET /api/order_assignment/assignments/BATCH-20231201120000-abc123
```

## Troubleshooting

### Common Issues

#### 1. Addon Not Appearing in Menu

**Symptoms:** Order Assignment menu items missing

**Solutions:**
- Clear CS-Cart cache: `Administration → Storage → Clear cache`
- Check addon status: Ensure it's activated
- Verify file permissions on addon directory
- Check for PHP errors in logs

#### 2. Orders Not Assigning

**Symptoms:** Assignment fails with errors

**Possible Causes:**
- No active couriers available
- Courier capacity exceeded
- Location mismatch (courier doesn't service delivery area)
- Database connection issues

**Debug Steps:**
1. Check courier status and capacity
2. Verify courier serviceable locations
3. Check database tables exist
4. Review error logs in `var/log/`

#### 3. UI Elements Not Loading

**Symptoms:** Blank pages or missing buttons

**Solutions:**
- Clear browser cache
- Check template files exist
- Verify language files loaded
- Check CSS/JS file permissions

#### 4. Database Errors

**Symptoms:** SQL errors during operation

**Solutions:**
- Ensure database user has proper permissions
- Check table structure matches schema
- Run database repair if needed
- Check for conflicting table names

### Error Codes Reference

| Error Code | Description | Solution |
|------------|-------------|----------|
| `NO_COURIER_AVAILABLE` | No couriers can service the location | Add couriers for that area |
| `CAPACITY_EXCEEDED` | Courier at maximum capacity | Increase capacity or add more couriers |
| `ORDER_ALREADY_ASSIGNED` | Order already assigned to courier | Check assignment history |
| `INVALID_ORDER_STATUS` | Order status prevents assignment | Change order status first |

### Performance Issues

**Slow Bulk Assignments:**
- Reduce batch size in settings
- Check database indexes
- Monitor server resources
- Consider upgrading hosting

**High Memory Usage:**
- Process smaller batches
- Clear old logs regularly
- Optimize database queries

## Best Practices

### Courier Management

1. **Regular Capacity Updates**: Adjust daily capacities based on courier performance
2. **Location Accuracy**: Keep serviceable locations up-to-date
3. **Contact Information**: Ensure courier contact details are current
4. **Performance Monitoring**: Track assignment success rates

### Order Processing

1. **Batch Processing**: Use bulk assignment for efficiency
2. **Priority Handling**: Assign urgent orders first
3. **Location Matching**: Ensure courier coverage matches order locations
4. **Status Tracking**: Monitor assignment status regularly

### System Maintenance

1. **Regular Backups**: Backup database before major changes
2. **Log Cleanup**: Archive old logs to maintain performance
3. **Performance Monitoring**: Monitor assignment success rates
4. **User Training**: Train staff on proper usage

### Security Considerations

1. **User Permissions**: Limit courier portal access appropriately
2. **API Security**: Use secure API keys for integrations
3. **Data Validation**: Validate all input data
4. **Audit Logging**: Maintain complete activity logs

---

## Support

For technical support or feature requests:
- Check the troubleshooting section above
- Review error logs in `var/log/`
- Contact the development team
- Check CS-Cart community forums

## Changelog

### Version 1.0.0
- Initial release
- Bulk order assignment functionality
- Courier management system
- API endpoints
- Courier portal
- Comprehensive logging and error handling
