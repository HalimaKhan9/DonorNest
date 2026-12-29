<div align="center">

<img src="assets/images/logo.svg" alt="DonorNest logo" width="80">

# DonorNest

**Where donors are always close.**

A blood donor finder for campus communities, built with PHP and MongoDB.

![PHP 8.2+](https://img.shields.io/badge/PHP-8.2%2B-777BB4?logo=php&logoColor=white)
![MongoDB](https://img.shields.io/badge/MongoDB-47A248?logo=mongodb&logoColor=white)
![JavaScript](https://img.shields.io/badge/JavaScript-vanilla-F7DF1E?logo=javascript&logoColor=black)
![License: MIT](https://img.shields.io/badge/License-MIT-A3142B)

</div>

![DonorNest home page](docs/screenshots/home.png)

## Overview

DonorNest helps people find a compatible blood donor nearby. Search by the patient's blood group and area, send a request, and get the donor's phone number once they accept.

> **Note:** Final blood matching and screening is done by the hospital. DonorNest is not a medical service.

## Features

- **Compatible donor search** by patient's blood group, city and area
- **Private phone numbers**, shown only to a requester whose request was accepted
- **90-day rest rule** that leaves recent donors out of the search automatically
- **Blood requests** marked normal or urgent, which donors accept or reject
- **Donor profiles** that owners can edit, switch off or delete at any time
- **Dashboard** for the donor profile, sent requests and received requests
- **Interactive compatibility checker** with live donor counts
- **Responsive and accessible** design that respects reduced-motion settings

## Screenshots

| Find donors | Dashboard |
|:---:|:---:|
| ![Donor search results](docs/screenshots/find-donors.png) | ![User dashboard](docs/screenshots/dashboard.png) |
| **Request form** | **Mobile** |
| ![Blood request form](docs/screenshots/request.png) | <img src="docs/screenshots/mobile.png" alt="Donor search on a phone" width="240"> |

## Tech stack

| Layer | Technology |
|---|---|
| Frontend | HTML5, CSS3, vanilla JavaScript |
| Backend | PHP 8.2+ |
| Database | MongoDB with the official PHP extension and library |
| Server | Apache |

## Getting started

These steps are for Windows with XAMPP.

### Requirements

- [XAMPP](https://www.apachefriends.org/) with PHP 8.2 or newer
- [MongoDB Community Server](https://www.mongodb.com/try/download/community)
- [MongoDB PHP extension](https://github.com/mongodb/mongo-php-driver/releases) 2.5 or newer
- [Composer](https://getcomposer.org/)

### Installation

1. Download or clone this repository into `C:\xampp\htdocs\donornest`.

2. Enable the MongoDB extension. Download the thread-safe x64 build for your PHP version, save the DLL as `C:\xampp\php\ext\php_mongodb.dll`, and add this line to `C:\xampp\php\php.ini`:

   ```ini
   extension=mongodb
   ```

3. In the project folder, install the dependencies and create your configuration file:

   ```powershell
   composer install
   copy config\config.example.php config\config.php
   ```

   If Composer reports that the zip extension is missing, enable `extension=zip` in `php.ini`.

4. Load the sample data and create the database index:

   ```powershell
   C:\xampp\php\php.exe seed\seed.php
   ```

   > **Warning:** This script deletes all existing data in the `donornest` database.

5. Start Apache and MongoDB, then open <http://localhost/donornest/>.

To use another folder name, update `base_url` in `config/config.php` and the `ErrorDocument` path in `.htaccess`.

### Demo accounts

Both accounts use the password `Demo@1234`. All sample names and phone numbers are fake.

| Email | Role |
|---|---|
| `donor@example.com` | Donor with received requests |
| `requester@example.com` | Requester with sent requests |

## Database design

The `donornest` database has three collections linked by ObjectId references. All application queries are in [`includes/db-queries.php`](includes/db-queries.php).

```mermaid
erDiagram
    users ||--o| donors : "donors.userId"
    users ||--o{ requests : "requests.requesterId"
    donors ||--o{ requests : "requests.donorId"
    users {
        ObjectId _id
        string name
        string email "unique index"
        string passwordHash
        string phone
        date createdAt
    }
    donors {
        ObjectId _id
        ObjectId userId
        string bloodGroup
        string city
        string area
        date lastDonation "or null"
        boolean available
        date createdAt
    }
    requests {
        ObjectId _id
        ObjectId requesterId
        ObjectId donorId
        string bloodGroup "patient"
        string hospital
        string urgency "Normal, Urgent"
        string status "Pending, Accepted, Rejected"
        date createdAt
    }
```

<details>
<summary><strong>Sample documents</strong></summary>

```js
// users
{
  _id: ObjectId("665f1c2e8a1b2c3d4e5f6a01"),
  name: "Demo Donor",
  email: "donor@example.com",
  passwordHash: "$2y$10$...",
  phone: "0300-0000001",
  createdAt: ISODate("2026-01-10T09:00:00Z")
}

// donors
{
  _id: ObjectId("665f1c2e8a1b2c3d4e5f6b01"),
  userId: ObjectId("665f1c2e8a1b2c3d4e5f6a01"),
  bloodGroup: "O-",
  city: "Faisalabad",
  area: "University Campus",
  lastDonation: null,
  available: true,
  createdAt: ISODate("2026-01-10T09:05:00Z")
}

// requests
{
  _id: ObjectId("665f1c2e8a1b2c3d4e5f6c01"),
  requesterId: ObjectId("665f1c2e8a1b2c3d4e5f6a02"),
  donorId: ObjectId("665f1c2e8a1b2c3d4e5f6b01"),
  bloodGroup: "A+",
  hospital: "Sample City Hospital",
  urgency: "Urgent",
  status: "Pending",
  createdAt: ISODate("2026-01-11T14:30:00Z")
}
```

</details>

## Blood compatibility

Donor search uses these red cell rules.

| Patient | Compatible donors |
|:---:|---|
| O- | O- |
| O+ | O+, O- |
| A- | A-, O- |
| A+ | A+, A-, O+, O- |
| B- | B-, O- |
| B+ | B+, B-, O+, O- |
| AB- | AB-, A-, B-, O- |
| AB+ | All groups |

## Security

- Passwords are hashed with `password_hash()`
- Forms are protected by CSRF tokens, and session cookies are `httpOnly` and `sameSite`
- Input is validated on the server and output is escaped
- Queries accept only text values, which prevents operator injection
- Ownership is checked on the server for every change
- Private folders are blocked from the browser

## Project structure

```
donornest/
├── assets/      Stylesheet, script, images and fonts
├── config/      Configuration (config.php is not committed)
├── docs/        Documentation and screenshots
├── includes/    Database queries, helpers and shared layout
├── seed/        Sample data script
└── *.php        Application pages
```

## Roadmap

- [ ] Email or SMS alerts for new requests
- [ ] Email and phone verification
- [ ] Password reset and account editing
- [ ] Map view with distance search
- [ ] Admin panel for reviewing donor profiles

## Credits

- [Gloock](https://github.com/duartp/gloock) and [Hanken Grotesk](https://github.com/marcologous/hanken-grotesk) fonts, under the SIL Open Font License 1.1 (see `assets/fonts`)
- Logo and illustrations made for this project

## License

Released under the [MIT License](LICENSE).
