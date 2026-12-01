# VELORIA

## Run locally

Run the PHP development server from the project root:

```powershell
$env:ADMIN_USERNAME = "nana203040"
$env:ADMIN_LOCAL_NO_LOGIN = "1"
php -S 127.0.0.1:8000 -t public
```

Open the storefront at `http://127.0.0.1:8000/` and the admin dashboard at `http://127.0.0.1:8000/?page=admin`. Setting `ADMIN_LOCAL_NO_LOGIN` to `1` skips the admin login only for requests from localhost. Leave it unset to require the configured `ADMIN_USERNAME` value (or `nana203040` when it is not set).

Customers can register and log in from the storefront. User records and password hashes are stored in `storage/data/users.json`; passwords are never stored as plain text. Products and orders are stored in `storage/data/products.json` and `storage/data/orders.json`. Product image uploads are limited to 5 MB and stored under `public/uploads/products/`.