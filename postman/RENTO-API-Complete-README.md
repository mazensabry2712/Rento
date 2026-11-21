# RENTO — Complete Postman Collection

## Import

1. Import `RENTO-API-Complete.postman_collection.json`.
2. Import and activate `RENTO-Local-Complete.postman_environment.json`.
3. Set `admin_password` in the environment to the seeded admin password. Do not save production credentials in the repository.
4. For local Herd, keep `base_url=http://rento.test/api/v1`. For another host, set it to `https://YOUR-HOST/api/v1`.
5. Run **00 - Setup & Admin Login / 01 - Login Admin** first. The collection stores the returned `admin_token`.

## Registration and approval

- Run each role's registration folder in order. Registration requests use **multipart/form-data** because current validation requires a private `identity_document`; the student additionally requires `verification_document`.
- Select the files manually in Postman. Accepted document formats are JPG, JPEG, PNG or PDF, up to 5 MB.
- Fill `religion_value`, `governorate_value`, `university_value`, `college_value` and `academic_year_value` using the exact values returned by the lookup requests.
- The Owner, Broker and Student flows review the identity document before approving the account. The Student flow also approves the student verification document before approving the user account.
- Account approval and student enrollment verification are separate decisions. Pending accounts do not receive a normal bearer token.

## Property workflows

- Create a student or tenant property using the Owner Property folder. New property creation requires governorate, city, floor number and detailed address. Tenant properties additionally require `air_conditioning=normal|air_conditioned`; do not send this field for student housing.
- The collection stores common IDs such as `property_id`, `photo_id`, `room_id`, `room_bed_id` and booking IDs after relevant successful requests.
- Upload requests use multipart form-data; choose local files manually.
- Archive, photo deletion, room deletion, account blocking, report resolution and settings changes are state-changing operations. Use only test records unless you intend the change.

## Booking, viewing and rental workflows

- Use an approved, published and available property for booking tests.
- Room/bed flows require available bed IDs from the room inventory response. A pending booking reserves its selected beds.
- Viewing appointments require a future viewing slot created by an owner/broker or company workspace.
- Rental and handover requests require a rental created from an approved booking. Check-in and check-out are separate handover requests.

## Company and Platform APIs

- Company routes use a separate `company_token`. Create a workspace and manager through the Platform Console first, then authenticate using `POST /company/auth/login`. Set `company_slug` to the workspace slug.
- Platform routes require a separate `platform_token` with the relevant `platform.permission`. A normal `admin_token` is not interchangeable. Obtain the token through an authorized Platform Console session.
- Staff, permission, role and status updates can change access immediately. Use test accounts.

## Payments, Google and Firebase

- Google requests require a real ID token from the configured OAuth client. Keep `google_id_token` and onboarding values private.
- Payment checkout requires a configured merchant and an approved booking. Kashier webhook requests must use the real provider payload and valid signature; the included body is only a shape example.
- Firebase push delivery requires configured service-account credentials and a running queue worker. Database notifications work independently of push delivery.

## Variables and responses

The collection declares workflow variables for tokens, IDs, lookup values, company/workspace IDs, handover IDs and payment IDs. Some IDs depend on a prior create/list response and are saved by test scripts; where no matching record exists, run the corresponding setup request first or set the ID manually.

The collection includes 292 requests grouped into 27 folders and is based on the API routes currently defined in `routes/api.php` on `main`.
