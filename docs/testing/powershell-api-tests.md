# CraftFlow — PowerShell API Testing Documentation

## 1. Overview

This document records the manual API tests performed on the CraftFlow backend using Windows PowerShell.

**Project:** CraftFlow — Local Workshop Custom Order & Inventory Management System

**Backend:** PHP

**Local server:** XAMPP Apache

**Base URL:** `http://localhost/CraftFlow/backend/index.php/api`

## 2. Authentication Tests

### 2.1 User Login

**Endpoint:** `POST /auth/login`

**Purpose:** Verify that a registered user can authenticate successfully.

```powershell
$body = @{
    username = "YOUR_TEST_USERNAME"
    password = "YOUR_TEST_PASSWORD"
} | ConvertTo-Json

Invoke-RestMethod `
    -Uri "http://localhost/CraftFlow/backend/index.php/api/auth/login" `
    -Method POST `
    -ContentType "application/json" `
    -Body $body `
    -SessionVariable craftSession
```

**Expected result:** Successful login and an authenticated session.

**Status:** PASS

### 2.2 Retrieve Authenticated User

**Endpoint:** `GET /auth/me`

```powershell
Invoke-RestMethod `
    -Uri "http://localhost/CraftFlow/backend/index.php/api/auth/me" `
    -Method GET `
    -WebSession $craftSession |
    ConvertTo-Json -Depth 5
```

**Expected result:** The authenticated user's profile is returned.

**Status:** PASS

### 2.3 User Logout

**Endpoint:** `POST /auth/logout`

**Expected result:** Successful logout and session invalidation.

**Status:** PASS

### 2.4 Verify Session Invalidation

**Endpoint:** `GET /auth/me`

**Expected result:** Authentication required after logout.

**Status:** PASS

## 3. Appointment API Tests

### 3.1 Retrieve Customer Appointments

**Endpoint:** `GET /appointments`

```powershell
$appointments = Invoke-RestMethod `
    -Uri "http://localhost/CraftFlow/backend/index.php/api/appointments" `
    -Method GET `
    -WebSession $craftSession

$appointments | ConvertTo-Json -Depth 8
```

**Expected result:** Only appointments belonging to the authenticated customer are returned.

**Observed result:** Successful response with an empty appointment list.

**Status:** PASS

### 3.2 Check Appointment Availability

**Endpoint:** `GET /appointments/availability`

```powershell
Invoke-RestMethod `
    -Uri "http://localhost/CraftFlow/backend/index.php/api/appointments/availability?appointment_date=2026-12-28&start_time=09%3A00&end_time=10%3A00" `
    -Method GET `
    -WebSession $craftSession |
    ConvertTo-Json -Depth 8
```

**Expected result:** Availability information is returned.

**Observed result:** `available: true`.

**Status:** PASS

### 3.3 Retrieve Appointment by ID

**Endpoint:** `GET /appointments/{id}`

```powershell
try {
    Invoke-RestMethod `
        -Uri "http://localhost/CraftFlow/backend/index.php/api/appointments/999999" `
        -Method GET `
        -WebSession $craftSession |
        ConvertTo-Json -Depth 8
}
catch {
    Write-Host "HTTP Status: $([int]$_.Exception.Response.StatusCode)"
    Write-Host $_.ErrorDetails.Message
}
```

**Expected result:** A 404 response for an appointment that does not exist.

**Observed result:** HTTP 404 — Appointment not found or access denied.

**Status:** PASS

## 4. Router Tests

### 4.1 Dynamic Route Parameter Extraction

**Test URL:** `/api/appointments/15`

**Expected result:**

- Controller: `AppointmentController@show`
- Parameter: `id = 15`

**Status:** PASS

### 4.2 Static Route Priority

**Test URL:** `/api/appointments/availability`

**Expected result:**

- Controller: `AppointmentController@checkAvailability`
- Parameters: Empty array

**Status:** PASS

### 4.3 Dynamic and Static Route Collision Prevention

The dynamic appointment route was registered before the static availability route.

The router correctly prioritized the static route.

**Status:** PASS

## 5. Test Summary

| Test | Result |
|---|---|
| User login | PASS |
| Retrieve authenticated user | PASS |
| Logout | PASS |
| Session invalidation | PASS |
| Customer appointment listing | PASS |
| Appointment availability | PASS |
| Dynamic appointment route | PASS |
| Static route priority | PASS |

## 6. Important Notes

- These are manual API tests performed using PowerShell.
- The test customer currently has no appointments.
- Appointment ID `999999` was deliberately used to verify the not-found response.
- Router tests used a temporary `router_test.php` file, which was removed after testing.
- Never commit real passwords, session tokens, or other credentials into this documentation.
- These tests do not represent complete coverage of all CraftFlow API endpoints.

## 7. Future Testing

Additional tests should cover:

- Customer registration.
- Service listing and retrieval.
- Service creation, update, and deletion.
- Appointment creation.
- Appointment approval and rejection.
- Appointment rescheduling and cancellation.
- Worker assignment.
- Appointment completion.
- Role-based access control.
- Input validation and error handling.

## 8. Service API Tests

### 8.1 Retrieve Services

**Endpoint:** `GET /services`

**Purpose:** Verify that services can be retrieved through the API.

**Observed result:** Existing services were returned successfully.

**Status:** PASS

### 8.2 Manager Service Management

**Endpoints:**
- `POST /services`
- `PUT /services/{id}`
- `DELETE /services/{id}`

**Purpose:** Verify that a MANAGER can create, update, and delete services.

**Observed results:**
- Created temporary service ID 11 successfully.
- Updated service ID 11 successfully.
- Deleted service ID 11 successfully.
- Created temporary service ID 12 successfully.
- Deleted service ID 12 successfully.

**Status:** PASS

### 8.3 Customer Service Management Restrictions

**Endpoints:**
- `POST /services`
- `PUT /services/9`
- `DELETE /services/9`

**Expected result:** HTTP 403 Forbidden with the message `Only managers can manage services`.

**Observed results:**
- Create: HTTP 403.
- Update: HTTP 403.
- Delete: HTTP 403.

**Status:** PASS

### 8.4 Worker Service Management Restrictions

**Endpoints:**
- `POST /services`
- `PUT /services/9`
- `DELETE /services/12`

**Expected result:** HTTP 403 Forbidden with the message `Only managers can manage services`.

**Observed results:**
- Create: HTTP 403.
- Update: HTTP 403.
- Delete: HTTP 403.

**Status:** PASS

### 8.5 Verify Service Data Integrity

**Purpose:** Verify that unauthorized requests and temporary test operations did not damage existing service records.

**Observed result:**
- Service ID 9: Dash Service — unchanged.
- Service ID 10: Dash Worker Service — unchanged.
- Temporary service IDs 11 and 12: deleted successfully.

**Status:** PASS

