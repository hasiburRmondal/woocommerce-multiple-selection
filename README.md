# woocommerce-multiple-selection
Adds a custom product type with repeatable quantity and dynamic attribute (flavor/option) selection, per-flavor stock/backorder logic, and "Notify Me" workflow.

#########################################################
Key Features
1. Multiple Selection Product Type
New product type: multiple_selection.
Allows defining quantity options (title, pieces, hold qty, price).
Allows defining flavor options:
Assign SKU, stock, Buy Back flag.
Bulk add via Select2 search.
Supports split mode (e.g., Flavor-6mg → Prefix + Nic Strength).
Custom add-to-cart form:
Quantity tab selection.
Dynamic flavor dropdowns.
Stock validation (supports Buy Back).
2. Stock & Flavor Management
Tracks per-flavor stock at add-to-cart and checkout.
Buy Back Order:
If enabled, flavor can be added regardless of stock (negative stock allowed).
Buy Back status shown in stock reports.
Automatic stock reduction/restock:
Reduces stock when order is placed.
Restores stock if order is cancelled, refunded, or failed.
3. Notify Me System
Customers can request notification when a flavor is back in stock.
Custom DB table wp_ms_notify_requests stores requests.
Automatic email triggers:
When stock transitions from 0 to >0.
When Buy Back Order is enabled (immediate email).
Admin receives request notification email.
Deduplicates repeated requests by same user/product/flavor.
4. Admin Reports
Notify Requests Report
Submenu under WooCommerce: Notify Requests.
Lists all requests with:
Name, email, product, flavor, SKU, nic strength, submitted date, status.
Filters:
Status filter (Pending / Notified).
Date range filter.
Color coding: Status visually distinguished.
CSV Export: Includes SKU, taxonomy, flavor, nic strength, status (with timestamp).
Flavor Stock Report
Submenu under WooCommerce: Flavor Stock Report.
Lists all flavors for multiple_selection products.
Searchable by SKU, product, taxonomy, flavor.
Status logic:
In Stock (green), Low Stock (orange ≤ 5), Out of Stock (red).
Buy Back (purple) if stock is negative.
Pagination and CSV export supported.
Installation
Copy plugin files to /wp-content/plugins/woocommerce-multiple-selection/.
Activate via WordPress Admin → Plugins.
Configuration
Add product → select Multiple Selection type.
Configure:
Flavor Attribute (taxonomy).
Quantity options.
Flavor options (SKU, stock, Buy Back).
Enable Split Flavor Mode if using suffix-based nic strength.
Notification Workflow
User selects Notify Me for out-of-stock flavor.
Request stored in ms_notify_requests table.
Email triggered:
Immediately if Buy Back enabled.
When stock updated from 0 → positive.
Reports
Notify Requests
View: WooCommerce → Notify Requests.
Filter by date and status.
Export CSV with details (including SKU and strength).
Flavor Stock
View: WooCommerce → Flavor Stock Report.
Filter by status (In Stock, Low Stock, Out of Stock, Buy Back).
Export CSV for offline analysis.
