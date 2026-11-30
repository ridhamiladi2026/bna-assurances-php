# BNA Assurances – Insurance Management Back-End (PHP)

A back-end application for managing an insurance company's clients, vehicles, contracts and claims, written in plain PHP with a PostgreSQL database and an MVC architecture built from scratch (no framework).

## Features

- **Clients and vehicles:** create and manage policyholders and their insured vehicles
- **Contracts:** contract lifecycle with automatically generated payment schedules
- **Payments:** track instalments and payments
- **Claims (sinistres):** declare claims and calculate reimbursements
- **Reliability score:** score clients based on their payment and claims history
- **Dashboard:** key figures for the business
- **Security:** authentication, sessions, "remember me" and password-reset tokens, input validation, audit log

## Architecture

```
src/
├── Core/          Router, App, Auth, Session, Database, Validator, View, Response, Lang
├── Controllers/   Request handling
├── Models/        Client, Vehicule, Contrat, Echeance, Paiement, Sinistre, Utilisateur, ...
└── Services/      Echeancier (schedules), Remboursement, ScoreFiabilite, Mailer
database/
└── schema.sql     PostgreSQL schema (12 tables)
```

## Tech stack

PHP · PostgreSQL · SQL · MVC

## Setup

1. Create a PostgreSQL database and run `database/schema.sql`.
2. Copy `config/config.php` to `config/config.local.php` and enter your database credentials (this file is not committed).

## Author

Ridha Miladi – [LinkedIn](https://linkedin.com/in/ridha-miladi-294214271)
