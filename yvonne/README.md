# Auto Parts Stock Management API

A RESTful API for the Auto Parts Stock Management System, designed for mobile app integration.

## Base URL

```
http://localhost/yvonne/api
```

## Authentication

The API uses token-based authentication. Include the token in the Authorization header:

```
Authorization: Bearer {your_token_here}
```

### Getting a Token

**Endpoint:** `POST /api/auth`

**Request Body:**
```json
{
    "username": "your_username",
    "password": "your_password"
}
```

**Response:**
```json
{
    "success": true,
    "message": "Login successful",
    "data": {
        "token": "abc123def456...",
        "expires_at": "2024-01-16 10:30:00",
        "user": {
            "id": 1,
            "username": "admin",
            "full_name": "System Administrator",
            "email": "admin@yvonne.com",
            "role": "admin"
        }
    },
    "timestamp": "2024-01-15 10:30:00"
}
```

### Logging Out

**Endpoint:** `POST /api/auth?action=logout`

Include your token in the Authorization header.

## API Endpoints

### 1. Authentication

| Method | Endpoint | Description | Auth Required |
|--------|-----------|-------------|---------------|
| POST | `/api/auth` | Login and get token | No |
| POST | `/api/auth?action=logout` | Logout (revoke token) | Yes |
| GET | `/api/auth` | Verify token | Yes |

### 2. Inventory/Parts

| Method | Endpoint | Description | Auth Required |
|--------|-----------|-------------|---------------|
| GET | `/api/inventory` | List all parts (with filters) | Yes |
| GET | `/api/inventory/{id}` | Get single part details | Yes |
| POST | `/api/inventory` | Create new part | Admin/Manager |
| PUT | `/api/inventory/{id}` | Update part | Admin/Manager |
| DELETE | `/api/inventory/{id}` | Delete part | Admin |
| GET | `/api/inventory?action=low-stock` | Get low stock items | Yes |

**Filters for GET /api/inventory:**
- `category_id` - Filter by category
- `status` - Filter by status (available, low_stock, out_of_stock, discontinued)
- `search` - Search in part name, number, or description
- `page` - Page number (default: 1)
- `limit` - Items per page (default: 20, max: 100)

**Create/Update Part Request Body:**
```json
{
    "part_number": "BRK-001",
    "part_name": "Brake Pad Set",
    "description": "Ceramic brake pads",
    "category_id": 2,
    "brand": "Brembo",
    "model_compatibility": "Universal",
    "supplier_id": 1,
    "cost_price": 25.00,
    "selling_price": 45.00,
    "quantity_in_stock": 50,
    "reorder_level": 15,
    "location_in_store": "A1-B1",
    "warranty_months": 18
}
```

### 3. Sales

| Method | Endpoint | Description | Auth Required |
|--------|-----------|-------------|---------------|
| GET | `/api/sales` | List all sales (with filters) | Yes |
| GET | `/api/sales/{id}` | Get sale details with items | Yes |
| POST | `/api/sales` | Create new sale | Yes |
| PUT | `/api/sales/{id}` | Update sale status | Admin/Manager |
| GET | `/api/sales?action=summary` | Get sales summary/report | Yes |

**Filters for GET /api/sales:**
- `customer_id` - Filter by customer
- `payment_status` - Filter by payment status (pending, paid, partial, overdue)
- `payment_method` - Filter by payment method (cash, card, credit, bank_transfer)
- `date_from` - Start date (YYYY-MM-DD)
- `date_to` - End date (YYYY-MM-DD)
- `page` - Page number
- `limit` - Items per page

**Create Sale Request Body:**
```json
{
    "customer_name": "John Doe",
    "customer_phone": "+254700000000",
    "items": [
        {
            "part_id": 1,
            "quantity": 2,
            "unit_price": 45.00
        },
        {
            "part_id": 3,
            "quantity": 1,
            "unit_price": 65.00
        }
    ],
    "tax_rate": 16,
    "discount_amount": 10.00,
    "payment_method": "cash",
    "payment_status": "paid",
    "notes": "Sale notes here"
}
```

### 4. Customers

| Method | Endpoint | Description | Auth Required |
|--------|-----------|-------------|---------------|
| GET | `/api/customers` | List all customers | Yes |
| GET | `/api/customers/{id}` | Get customer with sales history | Yes |
| POST | `/api/customers` | Create new customer | Yes |
| PUT | `/api/customers/{id}` | Update customer | Yes |
| DELETE | `/api/customers/{id}` | Delete/deactivate customer | Admin |

**Filters for GET /api/customers:**
- `search` - Search by name, phone, or email
- `customer_type` - Filter by type (retail, wholesale, garage)
- `page` - Page number
- `limit` - Items per page

**Create/Update Customer Request Body:**
```json
{
    "customer_name": "ABC Garage",
    "email": "abc@garage.com",
    "phone": "+254700000000",
    "address": "123 Main St",
    "city": "Nairobi",
    "customer_type": "garage",
    "credit_limit": 50000.00,
    "notes": "Regular customer"
}
```

### 5. Categories

| Method | Endpoint | Description | Auth Required |
|--------|-----------|-------------|---------------|
| GET | `/api/categories` | List all categories | Yes |
| GET | `/api/categories/{id}` | Get category details | Yes |
| POST | `/api/categories` | Create new category | Admin/Manager |
| PUT | `/api/categories/{id}` | Update category | Admin/Manager |
| DELETE | `/api/categories/{id}` | Delete category | Admin |

**Create/Update Category Request Body:**
```json
{
    "category_name": "Engine Parts",
    "description": "Parts related to engine",
    "parent_id": null
}
```

### 6. Suppliers

| Method | Endpoint | Description | Auth Required |
|--------|-----------|-------------|---------------|
| GET | `/api/suppliers` | List all suppliers | Yes |
| GET | `/api/suppliers/{id}` | Get supplier with parts | Yes |
| POST | `/api/suppliers` | Create new supplier | Admin/Manager |
| PUT | `/api/suppliers/{id}` | Update supplier | Admin/Manager |
| DELETE | `/api/suppliers/{id}` | Delete/deactivate supplier | Admin |

**Create/Update Supplier Request Body:**
```json
{
    "supplier_name": "Global Auto Parts Ltd",
    "contact_person": "John Smith",
    "email": "john@globalauto.com",
    "phone": "+1234567890",
    "address": "123 Supplier St",
    "city": "New York",
    "country": "USA"
}
```

## Response Format

All API responses follow this format:

```json
{
    "success": true|false,
    "message": "Description of the result",
    "data": { ... },
    "timestamp": "2024-01-15 10:30:00"
}
```

## HTTP Status Codes

- `200 OK` - Request successful
- `201 Created` - Resource created successfully
- `400 Bad Request` - Invalid request (missing fields, validation errors)
- `401 Unauthorized` - Invalid or missing token
- `403 Forbidden` - Insufficient permissions
- `404 Not Found` - Resource not found
- `405 Method Not Allowed` - HTTP method not allowed
- `500 Internal Server Error` - Server error

## Setup Instructions

1. **Run the API setup script:**
   ```
   http://localhost/yvonne/api/setup_api.php
   ```
   This creates the `api_tokens` table required for authentication.

2. **Test the API:**
   Visit `http://localhost/yvonne/api/` to see all available endpoints.

3. **Start making requests:**
   - First, authenticate using `POST /api/auth`
   - Use the returned token in the Authorization header for subsequent requests

## Example Usage (cURL)

### Login
```bash
curl -X POST http://localhost/yvonne/api/auth \
  -H "Content-Type: application/json" \
  -d '{"username": "admin", "password": "123538"}'
```

### Get All Parts (with token)
```bash
curl -X GET http://localhost/yvonne/api/inventory \
  -H "Authorization: Bearer YOUR_TOKEN_HERE"
```

### Create a Sale
```bash
curl -X POST http://localhost/yvonne/api/sales \
  -H "Content-Type: application/json" \
  -H "Authorization: Bearer YOUR_TOKEN_HERE" \
  -d '{
    "customer_phone": "+254700000000",
    "items": [
      {"part_id": 1, "quantity": 2}
    ],
    "payment_method": "cash"
  }'
```

## Notes

- Tokens expire after 24 hours (configurable in `api/config.php`)
- All POST and PUT requests expect JSON body
- Date format: YYYY-MM-DD (for filters)
- Pagination is available on list endpoints (default: 20 items per page)
- The API automatically logs out users with expired tokens
- Customer phone numbers are used to identify existing customers when creating sales

## Security

- All endpoints (except login) require authentication
- Tokens are stored securely in the database
- Passwords are never returned in API responses
- SQL injection protection via prepared statements
- XSS protection via output sanitization
