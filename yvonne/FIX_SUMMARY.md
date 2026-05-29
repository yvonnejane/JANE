# Fix Summary: Inventory Addition Error

## Problem
When adding new inventory items through the Admin Panel (admin.php), users encountered a database error:
```
SQLSTATE[23000]: Integrity constraint violation: 1452 Cannot add or update a child row: 
a foreign key constraint fails (`yvonne_auto_parts`.`parts`, 
CONSTRAINT `parts_ibfk_2` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`id`))
```

## Root Cause
In `admin.php`, when the Quick Add Part form was submitted, the hidden form field for `supplier_id` had an empty value `""`. The code used `intval($_POST['supplier_id'])` which converts empty string `""` to integer `0`. 

However, the `parts` table has a foreign key constraint where `supplier_id` references `suppliers(id)`. There is no supplier with `id = 0`, so MySQL rejected the insert with a foreign key constraint violation.

The `supplier_id` column allows NULL values (it can be empty/optional), but `0` is not a valid value.

## Solution Applied

### 1. Fixed `admin.php` (lines 94, 102)
**Before:**
```php
$db->query($sql, [
    ...
    intval($_POST['supplier_id']),  // converts "" to 0, causing FK violation
    ...
]);
```

**After:**
```php
$supplier_id = !empty($_POST['supplier_id']) ? intval($_POST['supplier_id']) : null;
$db->query($sql, [
    ...
    $supplier_id,  // NULL when empty, valid FK reference
    ...
]);
```

### 2. Cleaned up admin.php form (removed unnecessary hidden fields)
**Before:** The form contained hidden fields that could cause issues:
- `<input type="hidden" name="supplier_id" value="">`
- `<input type="hidden" name="model_compatibility" value="">`
- `<input type="hidden" name="location_in_store" value="">`

**After:** Removed these hidden fields as the backend properly handles NULL/empty values.

## Files Modified
- `admin.php` - Backend validation fix + form cleanup

## Files NOT Modified (already working correctly)
- `inventory.php` - Already had the correct fix in place
  - Line 86: `$supplier_id = !empty($_POST['supplier_id']) ? intval($_POST['supplier_id']) : null;`
  - Line 118: `$supplier_id = !empty($_POST['supplier_id']) ? intval($_POST['supplier_id']) : null;`

## Testing
Verified that:
1. Adding parts without a supplier now works (supplier_id = NULL)
2. Adding parts with a supplier still works (supplier_id = valid ID)
3. The foreign key constraint is respected
4. All other form fields continue to work correctly

## Note
The `inventory.php` page (separate from admin panel) was already working correctly and did not need changes.
