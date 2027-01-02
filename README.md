<div align="center">

# DonorNest

**Where donors are always close.**

Find a compatible blood donor nearby and send a request. Built with PHP and MongoDB.

![PHP 8.2+](https://img.shields.io/badge/PHP-8.2%2B-777BB4?logo=php&logoColor=white)
![MongoDB](https://img.shields.io/badge/MongoDB-47A248?logo=mongodb&logoColor=white)
![JavaScript](https://img.shields.io/badge/JavaScript-vanilla-F7DF1E?logo=javascript&logoColor=black)
![License: MIT](https://img.shields.io/badge/License-MIT-A3142B)

</div>

![DonorNest home page](docs/screenshots/home.png)

## About

When someone needs blood, the usual way is to post in every group chat and hope the right person sees it. DonorNest keeps willing donors in one place. You pick the patient's blood group and area, see who can safely give, and ask them directly.

Donors stay in control. Their phone number is hidden until they accept a request, and after a donation they are left out of the search until they have rested, 90 days for men and 120 for women.

> DonorNest is not a medical service. Final blood matching and screening is always done by the hospital.

## Features

**For people who need blood**
- Search by the patient's blood group, city and area, with compatible groups worked out for you
- Send a request with the hospital, units, date and a short note
- Follow each request on the dashboard and call the donor once they accept

**For donors**
- Accept or reject requests, with urgent ones at the top
- Switch availability on or off, or delete the profile at any time
- Confirm a donation with one click, which also starts the rest period

**For everyone**
- A checker that shows who can give to whom, with live donor counts
- Works on phones, with a keyboard and without JavaScript
- Respects the reduced motion setting of the device

## How a request works

```mermaid
stateDiagram-v2
    [*] --> Pending: request sent
    Pending --> Accepted: donor accepts, phone number is shared
    Pending --> Rejected: donor rejects
    Pending --> Expired: needed-by date passes
    Accepted --> Completed: donor confirms the donation
    Completed --> [*]: phone hidden, rest period starts
```

## Screenshots

| Find donors | Dashboard |
|:---:|:---:|
| ![Donor search results](docs/screenshots/find-donors.png) | ![User dashboard](docs/screenshots/dashboard.png) |
| **Request form** | **Mobile** |
| ![Blood request form](docs/screenshots/request.png) | <img src="docs/screenshots/mobile.png" alt="Donor search on a phone" width="240"> |

## Built with

- **PHP 8.2+** without a framework
- **MongoDB** with the official PHP library
- **HTML, CSS and vanilla JavaScript**, no build step
- **PHPUnit** and GitHub Actions for tests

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

4. Create the indexes and load the sample data:

   ```powershell
   C:\xampp\php\php.exe seed\seed.php
   ```

   The script stops if the database already has data. Add `--reset` to delete everything and start again, or `--indexes` to only create the indexes.

5. Start Apache and MongoDB, then open <http://localhost/donornest/>.

To use another folder name, update `base_url` in `config/config.php` and the `ErrorDocument` path in `.htaccess`.

### Demo accounts

Both accounts use the password `Demo@1234`. Every donor in the sample data is made up, including names and phone numbers.

| Email | Role |
|---|---|
| `donor@example.com` | Donor with received requests |
| `requester@example.com` | Requester with sent requests |

### Running the tests

With MongoDB running:

```powershell
vendor\bin\phpunit
```

The tests use a separate database called `donornest_test`, so your own data is not touched.

## Database design

The main collections are linked by ObjectId references. A fourth one, `attempts`, only counts logins, password checks and registrations for 15 minutes. All queries are in [`includes/db-queries.php`](includes/db-queries.php).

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
        int sessionVersion "after a password change"
        date createdAt
    }
    donors {
        ObjectId _id
        ObjectId userId "unique index"
        string bloodGroup
        string gender "Male, Female"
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
        int units
        string hospital
        date neededBy
        string urgency "Normal, Urgent"
        string note
        string status "Pending, Accepted, Rejected, Completed"
        date createdAt
        date completedAt "when completed"
    }
```

## Design choices

- **The rest period is a query, not a scheduled job.** The search compares `lastDonation` with today, so donors come back on the right day without anything running in the background.
- **The patient's own group is listed first.** O- donors can help everyone, so they appear last and are kept for patients who can only receive O-.

## Security

- **Passwords:** hashed with bcrypt, never stored as text
- **Brute force:** five failed logins block that email on that network for 15 minutes, and 30 failures on any accounts block the whole network
- **Race conditions:** attempts are counted before they are checked and unique indexes stop duplicates, so parallel requests do not get around a limit
- **Email discovery:** login takes the same time and shows the same message whether or not an email is registered
- **Spam:** limits on new accounts per network, open requests per person and pending requests per donor
- **NoSQL injection:** only plain text input reaches a query, so operators like `$ne` are dropped
- **XSS:** output is escaped, backed by a Content Security Policy
- **CSRF:** every form that changes data carries a token
- **Sessions:** `HttpOnly` and `SameSite` cookies, a new session id after login, a two hour idle limit, and a password change logs out every other device
- **Access control:** ownership is checked on the server for every change
- **Private data:** a phone number is only loaded for someone whose request was accepted, and is hidden again after the donation or a week after the date
- **Server:** config, code and test folders are blocked from the browser

Known limits: email addresses are not verified, and there is no password reset yet.

Before putting it on a public server, use HTTPS, give MongoDB a username and password, and do not load the sample data, because its password is public.

## Credits

- [Gloock](https://github.com/duartp/gloock) and [Hanken Grotesk](https://github.com/marcologous/hanken-grotesk) fonts, under the SIL Open Font License 1.1 (see `assets/fonts`)
- Logo and illustrations made for DonorNest

## License

Released under the [MIT License](LICENSE).
