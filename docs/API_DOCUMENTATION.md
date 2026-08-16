# StayRent REST API — Complete Documentation

**Base URL**: `http://localhost:8000/api`
**Version**: 1.0
**Format**: JSON (Content-Type: application/json)
**Database**: MariaDB 11.4 (MySQL 8.0 compatible)

---

## Table of Contents

1. [Authentication](#1-authentication)
2. [Response Format](#2-response-format)
3. [Error Handling](#3-error-handling)
4. [Auth Endpoints](#4-auth-endpoints)
5. [Property Endpoints](#5-property-endpoints)
6. [Booking Endpoints](#6-booking-endpoints)
7. [Favorite Endpoints](#7-favorite-endpoints)
8. [Review Endpoints](#8-review-endpoints)
9. [Service Endpoints](#9-service-endpoints)
10. [Service Request Endpoints](#10-service-request-endpoints)
11. [Service Provider Endpoints](#11-service-provider-endpoints)
12. [Subscription Endpoints](#12-subscription-endpoints)
13. [Notification Endpoints](#13-notification-endpoints)
14. [User/Profile Endpoints](#14-userprofile-endpoints)
15. [Complaint Endpoints](#15-complaint-endpoints)
16. [Emergency Endpoints](#16-emergency-endpoints)
17. [Message Endpoints](#17-message-endpoints)
18. [Owner Endpoints](#18-owner-endpoints)
19. [Admin Endpoints](#19-admin-endpoints)
20. [Database Schema Reference](#20-database-schema-reference)

---

## 1. Authentication

StayRent uses **JWT (JSON Web Token)** for authentication.

### Obtaining a Token

Send a POST request to `/api/auth/login.php`:

```json
{
  "email": "user@example.com",
  "password": "SecurePass123"
}
```

Response:
```json
{
  "success": true,
  "message": "Login successful",
  "data": {
    "token": "eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9...",
    "user": {
      "id": 1,
      "uuid": "a0eebc99-9c0b-4ef8-bb6d-6bb9bd380a11",
      "full_name": "John Doe",
      "email": "user@example.com",
      "role": "student"
    }
  }
}
```

### Using the Token

Include the token in the `Authorization` header for all authenticated requests:

```
Authorization: Bearer <token>
```

### Token Lifespan

Tokens expire after **24 hours** (86400 seconds). Revoked tokens are tracked in the `jwt_tokens` table.

---

## 2. Response Format

All endpoints return JSON with a consistent structure:

### Success Response
```json
{
  "success": true,
  "message": "Description of result",
  "data": { ... }
}
```

### Created Response (HTTP 201)
```json
{
  "success": true,
  "message": "Resource created",
  "data": { ... }
}
```

### Paginated Response
```json
{
  "success": true,
  "message": "Resources retrieved",
  "data": [ ... ],
  "pagination": {
    "page": 1,
    "per_page": 20,
    "total_items": 150,
    "total_pages": 8
  }
}
```

### Error Response
```json
{
  "success": false,
  "message": "Error description",
  "data": null
}
```

---

## 3. Error Handling

| HTTP Code | Meaning |
|-----------|---------|
| 400 | Bad Request / Validation Error |
| 401 | Unauthorized (no token or invalid token) |
| 403 | Forbidden (insufficient role/permissions) |
| 404 | Resource Not Found |
| 405 | Method Not Allowed |
| 409 | Conflict (duplicate data) |
| 413 | File Too Large |
| 415 | Unsupported Media Type |
| 500 | Internal Server Error |

---

## 4. Auth Endpoints

### POST /api/auth/register.php

Register a new user.

**Auth Required**: No

**Request Body**:
```json
{
  "full_name": "Rahul Sharma",
  "email": "rahul@gmail.com",
  "phone": "+919876543210",
  "password": "Secret@123",
  "role": "student"
}
```

**Valid Roles**: `student`, `owner`, `service_provider`

**Constraints**:
- Email must be unique
- Phone must be unique (if provided)
- Password validated server-side
- Role must be one of the valid values

**Response** (201):
```json
{
  "success": true,
  "message": "Registration successful",
  "data": {
    "token": "...",
    "user": {
      "id": 5,
      "uuid": "...",
      "full_name": "Rahul Sharma",
      "email": "rahul@gmail.com",
      "role": "student"
    }
  }
}
```

---

### POST /api/auth/login.php

Authenticate and receive a JWT token.

**Auth Required**: No

**Request Body**:
```json
{
  "email": "rahul@gmail.com",
  "password": "Secret@123"
}
```

**Response**:
```json
{
  "success": true,
  "message": "Login successful",
  "data": {
    "token": "...",
    "user": {
      "id": 5,
      "uuid": "...",
      "full_name": "Rahul Sharma",
      "email": "rahul@gmail.com",
      "role": "student"
    }
  }
}
```

**Errors**:
- 400: Empty body / missing fields
- 401: Invalid email or password

---

### POST /api/auth/logout.php

Revoke the current JWT token.

**Auth Required**: Yes

**Request Body**: Empty `{}`

**Response**:
```json
{
  "success": true,
  "message": "Logged out successfully"
}
```

---

### GET /api/auth/me.php

Get the current authenticated user's profile.

**Auth Required**: Yes

**Response**:
```json
{
  "success": true,
  "data": {
    "user": {
      "id": 5,
      "uuid": "...",
      "full_name": "Rahul Sharma",
      "email": "rahul@gmail.com",
      "role": "student"
    },
    "profile": {
      "bio": "...",
      "college_name": "..."
    }
  }
}
```

---

### POST /api/auth/forgot-password.php

Generate a password reset token.

**Auth Required**: No

**Request Body**:
```json
{
  "email": "user@example.com"
}
```

**Response**:
```json
{
  "success": true,
  "message": "If an account exists with that email, a reset link has been generated",
  "data": {
    "reset_token": "abc123..."
  }
}
```

**Note**: Always returns success for security (doesn't reveal if email exists).

---

## 5. Property Endpoints

### GET /api/properties/list.php

List all active properties with optional filters.

**Auth Required**: No

**Query Parameters**:
| Param | Type | Default | Description |
|-------|------|---------|-------------|
| page | int | 1 | Page number |
| per_page | int | 20 | Results per page |
| city | string | - | Filter by city |
| property_type_id | int | - | Filter by property type |
| room_type_id | int | - | Filter by room type |
| min_rent | float | - | Minimum rent amount |
| max_rent | float | - | Maximum rent amount |
| furnishing_status | string | - | `unfurnished`, `semi_furnished`, `fully_furnished` |
| is_available | int | 1 | Availability filter |

**Response**:
```json
{
  "success": true,
  "data": [
    {
      "id": 1,
      "owner_id": 2,
      "title": "2BHK Apartment in Koramangala",
      "property_type_id": 1,
      "property_type_name": "Apartment",
      "room_type_id": 5,
      "room_type_name": "2 BHK",
      "city": "Bangalore",
      "rent_amount": 25000.00,
      "deposit_amount": 50000.00,
      "is_available": 1,
      "status": "active",
      "average_rating": 4.5,
      "total_reviews": 12,
      "primary_image": "uploads/properties/abc.jpg"
    }
  ],
  "pagination": { ... }
}
```

---

### GET /api/properties/search.php

Premium smart-search endpoint powering the redesigned search modal.

**Auth Required**: No (anonymous results include `is_favorited = false`)

**Query Parameters**:
| Param | Type | Required | Description |
|-------|------|----------|-------------|
| q | string | No | Full-text keyword (matches title, address, city) |
| city | string | No | Exact city name |
| types[] | string[] | No | Property type slugs: `pg`, `hostel`, `apartment`, `flat`, `villa`, `house`, `shared_room`, `private_room`, `1bhk`, `2bhk`, `3bhk` |
| amenities[] | int[] | No | Amenity IDs; all selected must match (AND) |
| min_rent | float | No | Minimum monthly rent |
| max_rent | float | No | Maximum monthly rent |
| near_college | int | No | `1` to require proximity to a college (`nearby_locations` where `location_type = 'college'`) |
| radius_km | float | No (default 5) | Max distance from college, clamped 1–50 |
| availability | string | No | `today` \| `this_week` \| `next_month` (based on `available_from`) |
| sort_by | string | No (default `newest`) | `price_low` \| `price_high` \| `nearest` \| `rating` \| `newest` \| `popular` |
| lat, lng | float | No | User coordinates (used by `nearest` sort + `distance_km`) |
| page | int | No | Page number |
| per_page | int | No (default 20) | Results per page |

**Example**:
```
/api/properties/search.php?city=Bangalore&types[]=1bhk&types[]=2bhk
  &min_rent=10000&max_rent=30000&near_college=1&radius_km=5
  &availability=today&sort_by=nearest&lat=12.97&lng=77.59
```

**Response**:
```json
{
  "success": true,
  "message": "Data retrieved successfully",
  "data": {
    "items": [
      {
        "id": 1,
        "title": "2BHK in Koramangala",
        "property_type": "Apartment",
        "room_type": "2 BHK",
        "city": "Bangalore",
        "state": "Karnataka",
        "rent_amount": 25000.00,
        "average_rating": 4.5,
        "total_reviews": 12,
        "is_available": true,
        "is_verified": true,
        "is_favorited": false,
        "available_from": "2026-08-01",
        "latitude": 12.9352,
        "longitude": 77.6245,
        "college_distance": 1.5,
        "distance_km": null,
        "amenities": ["WiFi", "AC", "Parking"],
        "primary_image": null
      }
    ],
    "pagination": { "page": 1, "per_page": 20, "total_items": 4 }
  }
}
```

Note: each item includes `is_verified`, `is_favorited`, `amenities` (names array), `primary_image`, `college_distance` (min km to a college) and `distance_km` (from supplied lat/lng).

---

### GET /api/properties/featured.php

Get featured properties for the search modal's "Trending stays" section.

**Auth Required**: No

**Query Parameters**:
| Param | Type | Required | Description |
|-------|------|----------|-------------|
| limit | int | No (default 9) | Number of properties to return |

**Response**: Same item shape as `/search.php` (verified, amenities, favorited, college_distance).

---

### GET /api/locations/cities.php

City autocomplete for the search modal. Union of seeded `cities` rows plus distinct active-property cities.

**Auth Required**: No

**Query Parameters**:
| Param | Type | Required | Description |
|-------|------|----------|-------------|
| q | string | No | Search term (matches city name or state) |
| limit | int | No (default 8, max 12) | Max results |

**Response**:
```json
{ "success": true, "data": [ { "name": "Kolkata", "state": "West Bengal" } ] }
```

---

### GET /api/locations/reverse-geocode.php

Convert GPS coordinates into a city name (via OpenStreetMap Nominatim). Powers the "Use Current Location" button.

**Auth Required**: No

**Query Parameters**:
| Param | Type | Required | Description |
|-------|------|----------|-------------|
| lat | float | Yes | Latitude (−90 to 90) |
| lng | float | Yes | Longitude (−180 to 180) |

**Response**:
```json
{ "success": true, "data": { "lat": 22.5726, "lng": 88.3639, "city": "Kolkata", "state": "West Bengal" } }
```

---

### GET /api/properties/nearby.php

Find properties near a given location.

**Query Parameters**:
| Param | Type | Required | Description |
|-------|------|----------|-------------|
| latitude | float | Yes | User latitude |
| longitude | float | Yes | User longitude |
| radius_km | float | No (default: 5) | Search radius in km |
| page | int | No | Page number |

**Response**: Same format as `/list.php`, results include `distance_km`.

---

### GET /api/properties/detail.php?id=X

Get full property details.

**Query Parameters**:
| Param | Type | Required |
|-------|------|----------|
| id | int | Yes |

**Response**:
```json
{
  "success": true,
  "data": {
    "id": 1,
    "owner_id": 2,
    "title": "2BHK Apartment in Koramangala",
    "description": "...",
    "property_type_name": "Apartment",
    "room_type_name": "2 BHK",
    "address": "123 Main St",
    "city": "Bangalore",
    "latitude": 12.9716,
    "longitude": 77.5946,
    "rent_amount": 25000.00,
    "deposit_amount": 50000.00,
    "available_from": "2024-01-15",
    "total_rooms": 2,
    "total_bathrooms": 2,
    "floor_number": 3,
    "total_floors": 5,
    "furnishing_status": "semi_furnished",
    "average_rating": 4.5,
    "total_reviews": 12,
    "view_count": 150,
    "images": [
      {
        "id": 1,
        "image_path": "uploads/properties/abc.jpg",
        "is_primary": 1,
        "display_order": 0
      }
    ],
    "amenities": [
      { "id": 1, "name": "WiFi", "icon": "wifi" },
      { "id": 2, "name": "AC", "icon": "ac_unit" }
    ]
  }
}
```

**Errors**:
- 400: Missing `id`
- 404: Property not found

---

### POST /api/properties/create.php

Create a new property listing.

**Auth Required**: Yes (Owner)

**Request Body**: `multipart/form-data`

| Field | Type | Required | Description |
|-------|------|----------|-------------|
| title | string | Yes | Property title |
| description | string | No | Property description |
| property_type_id | int | Yes | Property type ID |
| room_type_id | int | No | Room type ID |
| address | string | Yes | Full address |
| city | string | Yes | City name |
| state | string | No | State name |
| latitude | float | No | Latitude |
| longitude | float | No | Longitude |
| rent_amount | float | Yes | Monthly rent |
| deposit_amount | float | No | Security deposit |
| available_from | date | No | Available from date |
| total_rooms | int | No | Number of rooms |
| total_bathrooms | int | No | Number of bathrooms |
| floor_number | int | No | Floor number |
| total_floors | int | No | Total floors |
| furnishing_status | string | No | `unfurnished`, `semi_furnished`, `fully_furnished` |
| amenities | string | No | Comma-separated amenity IDs (e.g., "1,2,3") |
| images[] | file[] | No | Property images (JPEG, PNG, WebP, GIF; max 5MB each) |

**Constraints**:
- Owner must have an active subscription
- Max images per plan: Free=2, Basic=5, Premium=20, Enterprise=100

**Response** (201):
```json
{
  "success": true,
  "message": "Property created successfully",
  "data": { "property_id": 1, ... }
}
```

---

### POST /api/properties/update.php?id=X

Update a property listing. Uses `$_GET['id']`.

**Auth Required**: Yes (Owner, must own property)

**Request Body**: Same fields as create (optional).

**Note**: Endpoint reads `id` from query parameter, not request body.

**Response**:
```json
{
  "success": true,
  "message": "Property updated successfully"
}
```

---

### POST /api/properties/delete.php?id=X

Delete a property. Uses `$_GET['id']`.

**Auth Required**: Yes (Owner, must own property)

**Note**: Endpoint reads `id` from query parameter.

**Response**:
```json
{
  "success": true,
  "message": "Property deleted successfully"
}
```

---

## 6. Booking Endpoints

### Booking Flow

```
Student creates booking (status: pending)
  → Owner approves (status: confirmed) OR rejects (status: cancelled)
    → Student makes payment (status: active)
      → Student cancels (status: cancelled, only while pending)
```

---

### POST /api/bookings/create.php

Create a new booking request.

**Auth Required**: Yes (Student)

**Request Body**:
```json
{
  "property_id": 1,
  "start_date": "2024-02-01",
  "end_date": "2024-08-01",
  "notes": "Moving in from Feb 1st"
}
```

**Constraints**:
- No self-booking (student cannot book own property)
- No duplicate active/pending bookings for same property
- Property must be `status=active` and `is_available=1`

**Response** (201):
```json
{
  "success": true,
  "message": "Booking created successfully",
  "data": { "booking_id": 1, ... }
}
```

**Errors**:
- 409: Booking already exists for this property

---

### GET /api/bookings/list.php

List bookings for the current user.

**Auth Required**: Yes

**Response**:
```json
{
  "success": true,
  "data": [
    {
      "id": 1,
      "property_id": 1,
      "student_id": 5,
      "owner_id": 2,
      "start_date": "2024-02-01",
      "end_date": "2024-08-01",
      "total_amount": 150000.00,
      "status": "pending",
      "property_title": "2BHK Apartment",
      "student_name": "Rahul Sharma",
      "owner_name": "Priya Patel"
    }
  ]
}
```

---

### GET /api/bookings/detail.php?id=X

Get booking details.

**Auth Required**: Yes

**Response**: Single booking object with full details.

---

### POST /api/bookings/approve.php

Approve a pending booking.

**Auth Required**: Yes (Owner, must own the property)

**Request Body**:
```json
{
  "id": 1
}
```

**Note**: Uses `getJsonInput()` — `id` must be in JSON body, not query param.

**Constraints**:
- Only pending bookings can be approved
- Owner must own the booking's property

**Response**:
```json
{
  "success": true,
  "message": "Booking approved"
}
```

---

### POST /api/bookings/reject.php

Reject a pending booking.

**Auth Required**: Yes (Owner)

**Request Body**:
```json
{
  "id": 1,
  "reason": "Property already occupied"
}
```

**Note**: Uses `reason` key (not `rejection_reason`).

**Response**:
```json
{
  "success": true,
  "message": "Booking rejected"
}
```

---

### POST /api/bookings/cancel.php

Cancel a booking.

**Auth Required**: Yes (Student)

**Request Body**:
```json
{
  "id": 1,
  "reason": "Found another property"
}
```

**Note**: Uses `reason` key (not `cancellation_reason`). Only `pending` bookings can be cancelled by student.

**Response**:
```json
{
  "success": true,
  "message": "Booking cancelled"
}
```

---

### POST /api/bookings/payment.php

Make a payment for a confirmed booking.

**Auth Required**: Yes (Student)

**Request Body**:
```json
{
  "id": 1,
  "amount": 25000.00,
  "payment_method": "upi",
  "transaction_id": "UPI123456789"
}
```

**Note**: Uses `getJsonInput()`. `id` must be in JSON body.

**Constraints**:
- Booking must be in `confirmed` status

**Note**: Only works when `PAYMENT_DRIVER=manual` (development/testing). In
production this endpoint returns HTTP 409 — payments must go through the
verified lifecycle below.

**Response**:
```json
{
  "success": true,
  "message": "Payment successful",
  "data": { "payment_id": 1, "transaction_id": "UPI123456789" }
}
```

### Verified Payment Lifecycle (Razorpay)

In production every paid entity (booking, owner subscription, food order,
food subscription) is paid through a server-side order verified by a signed
webhook. The client never reports its own transaction id as proof of payment.

1. **`POST /api/payments/create-order.php`** (auth: student/citizen/owner)
   ```json
   { "kind": "booking" | "food_order" | "food_subscription", "id": 123 }
   ```
   Creates a `payment_orders` row (status `created`). The amount is computed
   server-side. Response:
   ```json
   {
     "success": true,
     "data": {
       "payment_order_id": 42,
       "gateway_order_id": "order_XXXXXXXX",
       "amount": 2500.00,
       "currency": "INR",
       "gateway": "razorpay",
       "key_id": "rzp_live_XXXX"
     }
   }
   ```
   (In manual/dev mode `gateway` is `manual` and `gateway_order_id` is a
   synthetic value; the legacy pay endpoints confirm immediately.)

2. The client completes the Razorpay checkout with `key_id` + `gateway_order_id`.

3. **`POST /api/payments/webhook.php`** (public, signature-protected)
   Razorpay delivers `payment.captured` / `order.paid` / `payment.failed` /
   `payment.refunded`. The signature is `HMAC-SHA256(raw body, RAZORPAY_WEBHOOK_SECRET)`
   in the `x-razorpay-signature` header. On a valid capture the order is marked
   `paid`, the entity is confirmed (booking `active`, subscription `active`,
   food order `paid`) and the ledger `payments` row is written. Replays of the
   same capture are no-ops; amount/currency mismatches are rejected.

4. **`GET /api/payments/status.php?payment_order_id=42`** (auth: owner of order)
   (or `?kind=booking&id=123`) returns the current order status so the client
   can refresh after checkout. Never trust the client — only this server-side
   status is authoritative.

Owner subscription flow: `POST /api/subscriptions/subscribe.php` creates the
subscription in `pending` state (no payment recorded) and returns the checkout
payload; it becomes `active` only after the verified webhook.

---

## 7. Favorite Endpoints

### POST /api/favorites/toggle.php

Toggle (add/remove) a property from favorites.

**Auth Required**: Yes (Student)

**Request Body**:
```json
{
  "property_id": 1
}
```

**Response**:
```json
{
  "success": true,
  "message": "Added to favorites",
  "data": { "is_favorited": true }
}
```
or
```json
{
  "success": true,
  "message": "Removed from favorites",
  "data": { "is_favorited": false }
}
```

---

### GET /api/favorites/list.php

Get all favorite properties for current student.

**Auth Required**: Yes (Student)

**Response**:
```json
{
  "success": true,
  "data": [
    {
      "id": 1,
      "property_id": 1,
      "title": "2BHK Apartment",
      "rent_amount": 25000.00,
      "primary_image": "uploads/properties/abc.jpg",
      "favorited_at": "2024-01-15 10:30:00"
    }
  ]
}
```

---

### GET /api/favorites/check.php?property_id=X

Check if a property is in user's favorites.

**Auth Required**: Yes (Student)

**Response**:
```json
{
  "success": true,
  "data": { "is_favorited": true }
}
```

---

## 8. Review Endpoints

### GET /api/reviews/list.php?property_id=X

List reviews for a property.

**Auth Required**: No

**Query Parameters**:
| Param | Type | Required |
|-------|------|----------|
| property_id | int | Yes |

**Response**:
```json
{
  "success": true,
  "data": [
    {
      "id": 1,
      "student_id": 5,
      "student_name": "Rahul Sharma",
      "rating": 5,
      "comment": "Excellent place!",
      "owner_reply": "Thank you!",
      "created_at": "2024-01-15"
    }
  ]
}
```

---

### GET /api/reviews/property-summary.php?property_id=X

Get review summary (average, count).

**Auth Required**: No

**Response**:
```json
{
  "success": true,
  "data": {
    "average_rating": 4.5,
    "total_reviews": 12,
    "rating_distribution": {
      "5": 8,
      "4": 3,
      "3": 1,
      "2": 0,
      "1": 0
    }
  }
}
```

---

### POST /api/reviews/create.php

Create a review for a booked property.

**Auth Required**: Yes (Student)

**Request Body**:
```json
{
  "property_id": 1,
  "booking_id": 1,
  "rating": 5,
  "comment": "Great place, highly recommended!"
}
```

**Constraints**:
- One review per student per property
- `booking_id` is optional but recommended

**Response** (201):
```json
{
  "success": true,
  "message": "Review submitted successfully"
}
```

**Errors**:
- 409: Already reviewed this property

---

### POST /api/reviews/reply.php

Owner reply to a review.

**Auth Required**: Yes (Owner)

**Request Body**:
```json
{
  "id": 1,
  "owner_reply": "Thank you for your feedback!"
}
```

**Note**: Uses `id` key (not `review_id`).

**Constraints**:
- Owner must own the property
- Can only reply once (no editing)

**Response**:
```json
{
  "success": true,
  "message": "Reply added successfully"
}
```

**Errors**:
- 409: Already replied to this review

---

### POST /api/reviews/service.php

Review a service provider after a completed service request.

**Auth Required**: Yes (Student)

**Request Body**:
```json
{
  "service_request_id": 1,
  "rating": 5,
  "comment": "Excellent work!"
}
```

**Constraints**:
- Service request must be `completed`
- Only the student who created the request can review

**Response** (201):
```json
{
  "success": true,
  "message": "Service review submitted successfully"
}
```

---

## 9. Service Endpoints

### GET /api/services/categories.php

List all active service categories.

**Auth Required**: No

**Response**:
```json
{
  "success": true,
  "data": [
    {
      "id": 1,
      "name": "Electrician",
      "slug": "electrician",
      "description": "Electrical repairs, wiring, installations",
      "icon": "bolt",
      "commission_rate": 5.00
    }
  ]
}
```

**Seed Data**: General service categories (Electrician, Plumber, Carpenter, AC Repair, etc.) charge **5%** commission; food categories **Home Cook / Home Kitchen** charge **10%**.

General service categories (5%):
1. Electrician
2. Plumber
3. Carpenter
4. AC Repair
5. RO Repair
6. Cleaning
7. Pest Control
8. Painting
9. Moving Service
10. Internet Installation

---

## 10. Service Request Endpoints

### POST /api/service-requests/create.php

Create a new service request.

**Auth Required**: Yes (Student)

**Request Body**:
```json
{
  "category_id": 1,
  "title": "AC not cooling properly",
  "description": "AC is 2 years old, stopped cooling effectively",
  "address": "123 Main St, Bangalore",
  "latitude": 12.9716,
  "longitude": 77.5946,
  "scheduled_date": "2024-02-15",
  "scheduled_time": "10:00:00"
}
```

**Response** (201):
```json
{
  "success": true,
  "message": "Service request created",
  "data": { "request_id": 1, ... }
}
```

---

### GET /api/service-requests/list.php

List service requests for current user.

**Auth Required**: Yes

**For Students**: Returns their own requests.
**For Providers**: Returns requests in their category.

**Response**:
```json
{
  "success": true,
  "data": [
    {
      "id": 1,
      "student_id": 5,
      "provider_id": null,
      "category_id": 1,
      "category_name": "Electrician",
      "title": "AC not cooling properly",
      "status": "pending",
      "service_amount": 0,
      "scheduled_date": "2024-02-15",
      "created_at": "2024-02-10 08:30:00"
    }
  ]
}
```

---

### GET /api/service-requests/detail.php?id=X

Get service request details.

**Auth Required**: Yes

**Response**: Full service request object.

---

### POST /api/service-requests/accept.php

Provider accepts a pending service request.

**Auth Required**: Yes (Service Provider)

**Request Body**:
```json
{
  "id": 1,
  "service_amount": 500.00
}
```

**Constraints**:
- Provider's `category_id` must match request's `category_id`
- Request must be in `pending` status

**Note**: `service_amount` is required — provider quotes the price. Does NOT auto-calculate from `base_price`.

**Response**:
```json
{
  "success": true,
  "message": "Service request accepted"
}
```

**Errors**:
- 403: Category mismatch

---

### POST /api/service-requests/complete.php

Provider marks a service request as completed.

**Auth Required**: Yes (Service Provider)

**Request Body**:
```json
{
  "id": 1,
  "completion_notes": "Fixed the cooling issue. Recharged gas."
}
```

**Constraints**:
- Request must be in `accepted` or `in_progress` status
- Provider must be assigned to the request

**Note**: Marks the request completed, credits the provider wallet with the payout and writes a `commissions` row (source `service`, 5% for general service categories). The provider portal equivalent is `POST /services/api/jobs/status.php`.

**Response**:
```json
{
  "success": true,
  "message": "Service request completed"
}
```

---

### POST /api/service-requests/cancel.php

Cancel a service request.

**Auth Required**: Yes (Student)

**Request Body**:
```json
{
  "id": 1,
  "reason": "Found someone else"
}
```

**Constraints**:
- Only the student who created the request can cancel
- Request must be in `pending` or `accepted` status

**Response**:
```json
{
  "success": true,
  "message": "Service request cancelled"
}
```

---

## 11. Service Provider Endpoints

### GET /api/providers/nearby.php

Find nearby service providers.

**Query Parameters**:
| Param | Type | Required | Description |
|-------|------|----------|-------------|
| category_id | int | Yes | Service category |
| latitude | float | Yes | User latitude |
| longitude | float | Yes | User longitude |
| radius_km | float | No | Search radius (default: 5km) |

**Response**:
```json
{
  "success": true,
  "data": [
    {
      "id": 1,
      "user_id": 3,
      "full_name": "Vikram Singh",
      "category_name": "Electrician",
      "business_name": "Vikram Electricals",
      "rating": 4.8,
      "total_reviews": 45,
      "base_price": 500.00,
      "price_unit": "per visit",
      "distance_km": 2.3
    }
  ]
}
```

---

### GET /api/providers/detail.php?id=X

Get service provider details.

**Response**: Full provider object with user info, ratings, services.

---

### PUT /api/providers/profile.php

Update provider profile.

**Auth Required**: Yes (Service Provider)

**Request Body** (JSON, `PUT` method):
```json
{
  "business_name": "Vikram Electricals",
  "description": "Expert electrician with 10+ years experience",
  "experience_years": 10,
  "service_area": "Bangalore South",
  "base_price": 500.00,
  "price_unit": "per visit",
  "service_radius_km": 15.0,
  "skills": ["wiring", "panel installation", "AC repair"],
  "is_available": true
}
```

**Important**: Must use HTTP `PUT` method, not `PATCH`.

**Response**:
```json
{
  "success": true,
  "message": "Profile updated successfully"
}
```

---

### GET /api/providers/dashboard.php

Get provider dashboard data (stats + recent requests).

**Auth Required**: Yes (Service Provider)

**Response**:
```json
{
  "success": true,
  "data": {
    "stats": {
      "total_requests": 25,
      "completed_requests": 20,
      "pending_requests": 3,
      "total_earnings": 25000.00,
      "average_rating": 4.8,
      "total_reviews": 15
    },
    "recent_requests": [ ... ]
  }
}
```

---

## 12. Subscription Endpoints

### GET /api/subscriptions/plans.php

List all active subscription plans.

**Auth Required**: No

**Response**:
```json
{
  "success": true,
  "data": [
    {
      "id": 1,
      "name": "Free",
      "slug": "free",
      "price": 0.00,
      "duration_days": 30,
      "max_properties": 2,
      "features": ["2 property listings", "Basic analytics", "Standard support"]
    }
  ]
}
```

**Seed Plans**:
| Plan | Price | Duration | Max Properties |
|------|-------|----------|----------------|
| Free | ₹0 | 30 days | 2 |
| Basic | ₹499 | 30 days | 5 |
| Premium | ₹999 | 30 days | 20 |
| Enterprise | ₹2999 | 30 days | 100 |

---

### POST /api/subscriptions/subscribe.php

Subscribe to a plan.

**Auth Required**: Yes (Owner)

**Request Body**:
```json
{
  "plan_id": 2,
  "payment_method": "upi",
  "transaction_id": "UPI123456789"
}
```

**Response** (201):
```json
{
  "success": true,
  "message": "Subscription activated",
  "data": {
    "subscription_id": 1,
    "plan_name": "Basic",
    "end_date": "2024-03-15"
  }
}
```

---

### GET /api/subscriptions/current.php

Get current active subscription.

**Auth Required**: Yes (Owner)

**Response**:
```json
{
  "success": true,
  "data": {
    "subscription_id": 1,
    "plan_name": "Basic",
    "start_date": "2024-02-15",
    "end_date": "2024-03-15",
    "status": "active",
    "max_properties": 5
  }
}
```

---

### POST /api/subscriptions/cancel.php

Cancel active subscription.

**Auth Required**: Yes (Owner)

**Request Body**: Empty `{}`

**Response**:
```json
{
  "success": true,
  "message": "Subscription cancelled"
}
```

---

## 12.5 Food Order & Payout Endpoints

### POST /api/food/pay.php

Record payment for a food order or subscription (unlocks the provider payout).

**Auth Required**: Yes (Student / Citizen / Owner — must own the item)

**Request Body**:
```json
{
  "kind": "order",                // "order" | "subscription"
  "id": 123,
  "payment_method": "upi",
  "transaction_id": "TXN123"      // optional
}
```

**Constraints**:
- Item must exist and be owned by the caller
- Must not already be `paid` (double payment → `422`)

**Response**: `data.payment_status` = `"paid"`, provider notified.

### POST /services/api/food/orders/status.php (Provider Portal)

Provider marks a food order/subscription `completed` / `delivered`. On the first completion of a **paid** item, the provider is paid out **90%** and a **10%** commission row (`source = food_order | food_subscription`) is written — all in one transaction, idempotent via unique keys.

**Auth Required**: Yes (food provider session, must own the item)

**Request Body**:
```json
{
  "kind": "order",                // "order" | "subscription"
  "id": 123,
  "status": "delivered"           // "completed" | "delivered"
}
```

**Constraints**:
- Unpaid / cancelled / expired / already-completed items → `422`
- Another provider's item → `404`

**Response**: `data` contains `status` (`completed`), `commission_rate` (`10`), `commission_amount`, `provider_payout`, `payment_status`.

### GET /services/api/food/orders.php (Provider Portal)

Lists the provider's food orders and subscriptions; each item exposes `payment_status` (`unpaid`/`paid`).

---

## 13. Notification Endpoints

### GET /api/notifications/list.php

Get notifications for the current user.

**Auth Required**: Yes

**Query Parameters**:
| Param | Type | Default | Description |
|-------|------|---------|-------------|
| page | int | 1 | Page number |
| per_page | int | 20 | Results per page |

**Response**:
```json
{
  "success": true,
  "data": [
    {
      "id": 1,
      "title": "Booking Approved",
      "message": "Your booking for 2BHK Apartment has been approved",
      "type": "booking",
      "data": "{\"booking_id\":1}",
      "is_read": 0,
      "created_at": "2024-01-15 10:30:00"
    }
  ]
}
```

**Notification Types**: `booking`, `service`, `subscription`, `review`, `message`, `complaint`, `emergency`, `general`

---

### GET /api/notifications/unread-count.php

Get count of unread notifications.

**Auth Required**: Yes

**Response**:
```json
{
  "success": true,
  "data": {
    "unread_count": 5
  }
}
```

---

### POST /api/notifications/read.php

Mark notification(s) as read.

**Auth Required**: Yes

**Request Body**:
```json
{
  "id": 1
}
```

**Note**: Uses `id` key (not `notification_id`).

**Response**:
```json
{
  "success": true,
  "message": "Notification marked as read"
}
```

---

## 14. User/Profile Endpoints

### GET /api/users/profile.php

Get current user's full profile.

**Auth Required**: Yes

**Response**:
```json
{
  "success": true,
  "data": {
    "user": {
      "id": 5,
      "full_name": "Rahul Sharma",
      "email": "rahul@gmail.com",
      "phone": "+919876543210",
      "role": "student",
      "profile_photo": "uploads/profiles/abc.jpg",
      "city": "Bangalore"
    },
    "profile": {
      "date_of_birth": "1998-05-15",
      "gender": "male",
      "bio": "Software engineer",
      "college_name": "IIT Bangalore"
    }
  }
}
```

**Note**: Supports both `GET` (retrieve) and `PUT` (update).

---

### PUT /api/users/profile.php

Update profile.

**Auth Required**: Yes

**Request Body**:
```json
{
  "full_name": "Rahul Sharma",
  "phone": "+919876543210",
  "city": "Bangalore",
  "bio": "Updated bio",
  "date_of_birth": "1998-05-15",
  "gender": "male",
  "college_name": "IIT Bangalore"
}
```

**Response**:
```json
{
  "success": true,
  "message": "Profile updated successfully"
}
```

---

### POST /api/users/profile-photo.php

Upload profile photo.

**Auth Required**: Yes

**Request Body**: `multipart/form-data`

| Field | Type | Required |
|-------|------|----------|
| file | file | Yes (JPEG, PNG, WebP, GIF; max 5MB) |

**Note**: Field name must be `file`.

**Response**:
```json
{
  "success": true,
  "message": "Profile photo updated",
  "data": { "profile_photo": "uploads/profiles/abc.jpg" }
}
```

---

### POST /api/users/change-password.php

Change password.

**Auth Required**: Yes

**Request Body**:
```json
{
  "current_password": "OldPass@123",
  "new_password": "NewPass@456"
}
```

**Constraints**:
- Current password must match
- New password cannot be the same as current

**Response**:
```json
{
  "success": true,
  "message": "Password changed successfully"
}
```

---

## 15. Complaint Endpoints

### POST /api/complaints/create.php

File a new complaint.

**Auth Required**: Yes

**Request Body**:
```json
{
  "target_type": "property",
  "target_id": 1,
  "subject": "Maintenance issue not resolved",
  "description": "Reported water leak 2 weeks ago, still not fixed"
}
```

**Valid `target_type`**: `property`, `booking`, `service`, `user`, `other`

**Response** (201):
```json
{
  "success": true,
  "message": "Complaint filed successfully",
  "data": { "complaint_id": 1 }
}
```

---

### GET /api/complaints/list.php

List complaints for current user.

**Auth Required**: Yes

**Response**:
```json
{
  "success": true,
  "data": [
    {
      "id": 1,
      "target_type": "property",
      "subject": "Maintenance issue not resolved",
      "status": "open",
      "created_at": "2024-01-15"
    }
  ]
}
```

---

## 16. Emergency Endpoints

### POST /api/emergency/alert.php

Trigger an SOS emergency alert.

**Auth Required**: Yes

**Request Body**:
```json
{
  "latitude": 12.9716,
  "longitude": 77.5946,
  "message": "Help! I need assistance",
  "alert_type": "sos"
}
```

**Valid `alert_type`**: `sos`, `fire`, `medical`, `theft`, `other`

**Response** (201):
```json
{
  "success": true,
  "message": "Emergency alert sent"
}
```

---

### POST /api/emergency/share-location.php

Share current location with emergency contacts.

**Auth Required**: Yes

**Request Body**:
```json
{
  "latitude": 12.9716,
  "longitude": 77.5946,
  "message": "Check my location"
}
```

**Response**:
```json
{
  "success": true,
  "message": "Location shared successfully"
}
```

---

### GET /api/emergency/contacts.php

List emergency contacts for current user.

**Auth Required**: Yes

**Response**:
```json
{
  "success": true,
  "data": [
    {
      "id": 1,
      "name": "Mom",
      "phone": "+919876543210",
      "relationship": "Mother",
      "is_primary": 1
    }
  ]
}
```

---

### POST /api/emergency/contacts.php

Add an emergency contact.

**Auth Required**: Yes

**Request Body**:
```json
{
  "name": "Dad",
  "phone": "+919876543211",
  "relationship": "Father",
  "is_primary": 0
}
```

**Response** (201):
```json
{
  "success": true,
  "message": "Emergency contact added"
}
```

---

### DELETE /api/emergency/contacts.php?id=X

Delete an emergency contact.

**Auth Required**: Yes

**Response**:
```json
{
  "success": true,
  "message": "Emergency contact deleted"
}
```

---

## 17. Message Endpoints

### POST /api/messages/send.php

Send a message to another user.

**Auth Required**: Yes

**Request Body**:
```json
{
  "receiver_id": 2,
  "message": "Is the property still available?"
}
```

**Constraints**:
- Cannot send message to self
- `receiver_id` must be a valid user
- `message` cannot be empty

**Response** (201):
```json
{
  "success": true,
  "message": "Message sent"
}
```

**Note**: Also creates a notification for the receiver.

---

### GET /api/messages/conversations.php

List conversations for current user.

**Auth Required**: Yes

**Response**:
```json
{
  "success": true,
  "data": [
    {
      "conversation_id": 1,
      "other_user_id": 2,
      "other_user_name": "Priya Patel",
      "other_user_photo": "...",
      "last_message": "Yes, it's available",
      "last_message_at": "2024-01-15 12:30:00",
      "unread_count": 2
    }
  ]
}
```

---

### GET /api/messages/list.php?conversation_id=X

List messages in a conversation.

**Auth Required**: Yes

**Response**:
```json
{
  "success": true,
  "data": [
    {
      "id": 1,
      "sender_id": 5,
      "message": "Is the property still available?",
      "is_read": 1,
      "created_at": "2024-01-15 10:30:00"
    }
  ]
}
```

---

## 18. Owner Endpoints

### GET /api/owner/dashboard.php

Get owner dashboard data.

**Auth Required**: Yes (Owner)

**Response**:
```json
{
  "success": true,
  "data": {
    "stats": {
      "total_properties": 5,
      "active_properties": 4,
      "total_bookings": 12,
      "active_bookings": 3,
      "total_revenue": 75000.00,
      "average_rating": 4.5,
      "total_reviews": 25
    },
    "recent_bookings": [ ... ]
  }
}
```

---

### POST /api/owner/verify.php

Submit verification documents.

**Auth Required**: Yes (Owner)

**Request Body**: `multipart/form-data`

| Field | Type | Required |
|-------|------|----------|
| government_id_type | string | Yes (e.g., "Aadhaar", "PAN") |
| government_id_number | string | Yes |
| government_id_photo | file | Yes (JPEG, PNG) |
| ownership_proof_photo | file | Yes (JPEG, PNG) |

**Note**: File fields must be named exactly as above. Uses `$_FILES['government_id_photo']` and `$_FILES['ownership_proof_photo']`.

**Constraints**:
- Only JPEG, PNG, WebP, GIF allowed (max 5MB)
- `.php` files are rejected

**Response** (201):
```json
{
  "success": true,
  "message": "Verification documents submitted"
}
```

**Errors**:
- 409: Already submitted (wait for admin review)

---

### GET /api/owner/verification-status.php

Get current verification status.

**Auth Required**: Yes (Owner)

**Response**:
```json
{
  "success": true,
  "data": {
    "status": "pending",
    "police_verification_status": "pending",
    "submitted_at": "2024-01-15",
    "verified_at": null,
    "admin_remarks": null
  }
}
```

**Status Values**: `pending`, `verified`, `rejected`

---

## 19. Admin Endpoints

### GET /api/admin/stats.php

Get platform statistics.

**Auth Required**: Yes (Admin)

**Response**:
```json
{
  "success": true,
  "data": {
    "total_users": 150,
    "total_students": 120,
    "total_owners": 20,
    "total_providers": 10,
    "total_properties": 80,
    "active_properties": 65,
    "total_bookings": 200,
    "active_bookings": 45,
    "total_service_requests": 100,
    "completed_services": 70,
    "total_revenue": 1500000.00,
    "total_commissions": 150000.00
  }
}
```

---

### GET /api/admin/users/list.php

List all users with optional filters.

**Query Parameters**:
| Param | Type | Description |
|-------|------|-------------|
| role | string | Filter by role |
| page | int | Page number |
| per_page | int | Results per page |

---

### POST /api/admin/users/toggle-active.php

Activate/deactivate a user.

**Request Body**:
```json
{
  "user_id": 5,
  "is_active": 0
}
```

---

### GET /api/admin/properties/list.php

List all properties.

**Query Parameters**:
| Param | Type | Description |
|-------|------|-------------|
| status | string | Filter by status |
| page | int | Page number |

---

### POST /api/admin/properties/approve.php

Approve or reject a property.

**Request Body**:
```json
{
  "id": 1,
  "action": "approve"
}
```

**Valid `action`**: `approve`, `reject`

**Note**: Requires both `id` and `action` in JSON body.

---

### GET /api/admin/bookings.php

List all bookings.

---

### GET /api/admin/service-requests.php

List all service requests.

---

### GET /api/admin/complaints/list.php

List all complaints.

---

### POST /api/admin/complaints/update.php

Update complaint status.

**Request Body**:
```json
{
  "complaint_id": 1,
  "status": "resolved",
  "admin_remarks": "Issue has been addressed"
}
```

---

### GET /api/admin/subscriptions.php

List all subscriptions.

---

### GET /api/admin/payments.php

List all payments.

---

### POST /api/admin/providers/verify.php

Approve/reject a service provider.

**Request Body**:
```json
{
  "provider_id": 1,
  "is_verified": 1,
  "police_verification_status": "verified"
}
```

---

### GET /api/admin/emergency-alerts.php

List all emergency alerts.

---

### POST /api/admin/emergency-alerts/update.php

Update emergency alert status.

**Request Body**:
```json
{
  "alert_id": 1,
  "status": "resolved"
}
```

---

## 20. Database Schema Reference

### 33 Tables Overview

| # | Table | Purpose |
|---|-------|---------|
| 1 | users | Core user data (auth, profile, location) |
| 2 | user_profiles | Extended profile (DOB, bio, college) |
| 3 | email_verifications | Email verification tokens |
| 4 | password_resets | Password reset tokens |
| 5 | jwt_tokens | JWT session management |
| 6 | owner_verifications | Owner government ID + police verification |
| 7 | subscription_plans | Platform plans (Free, Basic, Premium, Enterprise) |
| 8 | owner_subscriptions | Active owner subscriptions |
| 9 | property_types | Property type categories |
| 10 | room_types | Room type categories |
| 11 | properties | Property listings |
| 12 | property_images | Property photos |
| 13 | amenities | Amenity definitions |
| 14 | property_amenities | Property ↔ Amenity junction |
| 15 | bookings | Property bookings |
| 16 | favorites | Student favorite properties |
| 17 | service_categories | Service type definitions (10 types) |
| 18 | service_providers | Provider profiles + stats |
| 19 | service_requests | Service job requests |
| 20 | service_reviews | Service provider reviews |
| 21 | commissions | Platform commission records |
| 22 | reviews | Property reviews |
| 23 | payments | All payment records |
| 24 | notifications | User notifications |
| 25 | conversations | User conversation threads |
| 26 | messages | Individual messages |
| 27 | nearby_locations | Property nearby points of interest |
| 28 | emergency_contacts | User emergency contacts |
| 29 | emergency_alerts | SOS/emergency alert logs |
| 30 | complaints | User complaints |
| 31 | verification_documents | Generic verification docs |
| 32 | admin_logs | Admin action audit trail |
| 33 | platform_settings | Platform configuration |

### Key Relationships

```
users (1) ──→ (1) user_profiles
users (1) ──→ (N) properties
users (1) ──→ (N) bookings (as student)
users (1) ──→ (N) bookings (as owner)
users (1) ──→ (N) favorites
users (1) ──→ (N) reviews (as student)
users (1) ──→ (N) notifications
users (1) ──→ (N) messages
users (1) ──→ (N) emergency_contacts
users (1) ──→ (N) emergency_alerts
users (1) ──→ (N) complaints
users (1) ──→ (1) service_providers
users (1) ──→ (1) owner_verifications
users (1) ──→ (N) owner_subscriptions

properties (1) ──→ (N) property_images
properties (1) ──→ (N) property_amenities
properties (1) ──→ (N) bookings
properties (1) ──→ (N) reviews

service_categories (1) ──→ (N) service_providers
service_providers (1) ──→ (N) service_requests (as provider)
service_requests (1) ──→ (N) service_reviews
service_requests (1) ──→ (N) commissions
```

### Seed Data Summary

| Table | Records |
|-------|---------|
| users | 1 admin (admin@stayrent.com / Admin@123) — dev/test only, seeded from database/seeds/dev_baseline.sql |
| property_types | 7 types |
| room_types | 11 types |
| amenities | 20 amenities |
| service_categories | 10 general categories (5% commission each) + Home Cook / Home Kitchen (10%) |
| subscription_plans | 4 plans (Free/Basic/Premium/Enterprise) |
| platform_settings | 9 settings |

---

## Appendix: File Upload Rules

**Allowed MIME Types**: `image/jpeg`, `image/png`, `image/gif`, `image/webp`

**Max File Size**: 5MB per file

**Rejected Extensions**: `.php`, `.phtml`, `.php3`, `.php4`, `.php5`, `.php7`, `.pht`, `.phar`

**Storage Path**: `D:\StayRent\api\uploads\`

**Access URL**: `http://localhost:8000/uploads/...`

---

## Appendix: Known Design Notes

1. **properties/update.php and properties/delete.php** read `id` from `$_GET['id']` (query parameter), not from JSON body.
2. **bookings/approve.php, reject.php, cancel.php, payment.php** read `id` from JSON body via `getJsonInput()`.
3. **bookings/cancel.php and reject.php** use the key `reason` (not `cancellation_reason` or `rejection_reason`).
4. **reviews/reply.php** uses the key `id` (not `review_id`).
5. **notifications/read.php** uses the key `id` (not `notification_id`).
6. **service-requests/accept.php** requires `service_amount` — provider quotes the price; it does NOT auto-calculate from `base_price`.
7. **service-requests/complete.php** and **services/api/jobs/status.php** both write a `commissions` row (source `service`) and credit the provider wallet with the payout — general services at 5%, food providers at 10% (`FOOD_COMMISSION_RATE`).
8. **users/profile.php** supports both `GET` and `PUT` methods.
9. **Admin properties/approve.php** requires both `id` and `action` in JSON body.
