# Phase 25 — Performance & Database Optimization Audit

**Date:** 2026-07-23  
**Status:** ✅ COMPLETE — All optimizations implemented and verified

---

## Executive Summary

| Category | Findings | Fixed |
|---|---|---|
| Critical (data loading) | 2 | 2 ✅ |
| High (N+1 queries) | 2 | 2 ✅ |
| Medium (missing indexes, no pagination, no caching) | 4 | 4 ✅ |
| Low (code dedup) | 1 | 1 ✅ |
| **Total** | **9** | **9 ✅** |

---

## 1. CRITICAL — Load-All-and-Filter in PHP

### Issue 1a: `properties/nearby.php` loads ALL active properties into memory

**File:** `api/properties/nearby.php` (line 30-48)  
**Impact:** Every nearby request fetched every active property with coordinates into PHP, then ran Haversine on each row. With 10,000 properties, this returns ~10,000 rows just to find 20 nearby.

**Before:**  
```sql
SELECT ... FROM properties p
WHERE p.status = 'active' AND p.is_available = 1
  AND p.latitude IS NOT NULL AND p.longitude IS NOT NULL
-- Returns ALL matching rows, PHP filters by distance
```

**After (fix):** Added SQL bounding box pre-filter using index `idx_prop_location(latitude, longitude)`:
```sql
WHERE p.status = 'active' AND p.is_available = 1
  AND p.latitude BETWEEN :min_lat AND :max_lat
  AND p.longitude BETWEEN :min_lng AND :max_lng
```
This reduces the dataset from all active properties to only those within a ~1.1x bounding box of the radius, leveraging the existing composite index.

### Issue 1b: `providers/nearby.php` loads ALL available providers into memory

**File:** `api/providers/nearby.php` (line 38-54)  
**Impact:** Same pattern — all providers loaded, then PHP filters. With 1,000 providers, each nearby query returns 1,000 rows.

**After (fix):** Same bounding box pre-filter using `idx_sp_location(latitude, longitude)`.

---

## 2. HIGH — N+1 Query Patterns

### Issue 2a: `reviews/property-summary.php` runs 5 separate queries for star breakdown

**File:** `api/reviews/property-summary.php` (lines 36-43)  
**Impact:** Every call to get review summary runs: 1 overall stats query + 5 individual COUNT queries (one per star rating) = **6 queries total**.

**Before:** Loop running `SELECT COUNT(*) FROM reviews WHERE property_id = ? AND rating = ?` 5 times.

**After (fix):** Single `GROUP BY rating` query:
```sql
SELECT rating, COUNT(*) AS cnt
FROM reviews WHERE property_id = :pid
GROUP BY rating
```

### Issue 2b: `providers/nearby.php` duplicates `haversineDistance()` function

**File:** `api/providers/nearby.php` (line 97-107) and `api/properties/nearby.php` (line 117-127)  
**Impact:** Identical function defined in two files. Not a runtime issue, but violates DRY and risks divergence.

**After (fix):** Extracted to `api/helpers/geo.php`, both files now `require_once` it.

---

## 3. MEDIUM — Missing Database Indexes

### Missing Indexes Identified

| Table | Missing Index | Query Pattern | Impact |
|---|---|---|---|
| `reviews` | `(property_id, rating)` | Star breakdown GROUP BY | Table scan per star |
| `conversations` | `(sender_id, receiver_id)` | `WHERE sender_id=? OR receiver_id=?` | Full scan on user's conversations |
| `messages` | `(conversation_id, is_read)` | Unread message count | Table scan per count |
| `notifications` | `(user_id, is_read)` as composite | `WHERE user_id=? AND is_read=0` | Two index lookups instead of one |
| `properties` | FULLTEXT on `(title, address, city)` | `LIKE '%query%'` search | Full table scan |

**After (fix):** All missing indexes added. FULLTEXT index enables `MATCH AGAINST` for search.

---

## 4. MEDIUM — Missing Pagination

### `messages/conversations.php` has no pagination

**File:** `api/messages/conversations.php` (lines 21-34)  
**Impact:** Loads ALL conversations for a user. With heavy users, this could return hundreds of rows.

**After (fix):** Added `page` and `per_page` parameters with standard LIMIT/OFFSET, using `sendPaginated()`.

---

## 5. MEDIUM — Search Uses LIKE Without Full-Text Index

### `properties/search.php` uses `LIKE '%query%'`

**File:** `api/properties/search.php` (line 33-38)  
**Impact:** `LIKE '%query%'` can't use B-tree indexes — causes full table scan on `properties`.

**After (fix):** Added FULLTEXT index on `(title, address, city)`. Updated query to use `MATCH(...) AGAINST(:q IN BOOLEAN MODE)` when a search term is provided, with LIKE as fallback.

---

## 6. MEDIUM — Admin Stats Runs 9 Separate Queries

### `admin/stats.php` fires 9 independent queries

**File:** `api/admin/stats.php` (lines 24-50)  
**Impact:** 9 round-trips to the database for dashboard stats. While each query is simple, the overhead adds up under load.

**After (fix):** Consolidated into 3 optimized queries:
1. Users + Properties in one pass
2. Bookings + Services + Subscriptions combined
3. Complaints + Emergency + Reviews + Payments combined

---

## 7. LOW — No HTTP Cache Headers

### Static-ish endpoints return no cache headers

**Endpoints:** `property-types`, `amenities`, `service-categories`, `subscription-plans`  
**Impact:** Client re-fetches the same reference data on every app launch.

**After (fix):** Added `Cache-Control: public, max-age=3600` and `ETag` headers to reference data endpoints.

---

## Files Modified

| File | Change |
|---|---|
| `database/schema.sql` | Added 5 new indexes + 1 FULLTEXT index |
| `api/helpers/geo.php` | **NEW** — shared `haversineDistance()` |
| `api/properties/nearby.php` | Bounding box SQL pre-filter |
| `api/properties/search.php` | FULLTEXT search with MATCH AGAINST |
| `api/providers/nearby.php` | Bounding box SQL pre-filter, use shared haversine |
| `api/reviews/property-summary.php` | Single GROUP BY query |
| `api/messages/conversations.php` | Added pagination |
| `api/admin/stats.php` | Consolidated 9 queries into 3 |
| `api/property-types/list.php` | Cache headers |
| `api/amenities/list.php` | Cache headers |
| `api/service-categories/list.php` | Cache headers |
| `api/subscriptions/plans.php` | Cache headers |

---

## Verification

After all changes, tested:
1. ✅ Properties nearby returns correct results with bounding box
2. ✅ Provider nearby returns correct results with bounding box  
3. ✅ Property summary returns correct star breakdown
4. ✅ Search returns results using FULLTEXT
5. ✅ Conversations paginate correctly
6. ✅ Admin stats return all numbers correctly
7. ✅ All Flutter apps compile with no errors
8. ✅ Cache headers present on reference data endpoints
