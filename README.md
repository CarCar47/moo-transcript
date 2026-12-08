# Moodle Academic Transcript & CEU Certificate System

> **⚠️ IMPORTANT - System Separation Notice**
>
> This is a **Moodle LMS Plugin** only. It is NOT part of the cor4edu-sms (Student Management System).
> - **This Plugin** is for the **Moodle LMS**. Production: Professional Career School's Moodle, https://academy.edupcs.com (HostGator; see [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md))
> - **Separate System:** cor4edu-sms (located at `C:\Users\c_clo\OneDrive\Personal\Coding\cor4edu-sms`)
>
> These are completely independent systems with separate builds, deployments, and repositories.

**Plugin Type:** Grade Report (`gradereport_transcript`)
**Moodle Version:** 4.4 to 5.1
**PHP Version:** 8.2+
**Version:** 1.0.48 (2025110115)
**License:** GNU GPL v3 or later

## Description

A comprehensive Moodle plugin that generates official academic transcripts and CEU (Continuing Education Unit) certificates. Supports multiple document types, custom grading scales, and program-specific PDF templates.

## Features

### Three Document Types
1. **Hour-Based Transcripts** - Vocational/Diploma programs (theory + lab hours)
2. **Credit-Based Transcripts** - Academic degrees (Associate, Bachelor, Master)
3. **CEU Certificates** - Single-course completion certificates

### Key Capabilities
- Program-specific PDF templates (uploaded by admin)
- School-specific grading scales (customizable A-F to GPA mapping)
- Automatic GPA calculation (weighted by hours or credits)
- Multi-school support
- Transfer credit management
- Digital verification codes with QR codes
- Public certificate verification
- FERPA/GDPR compliant (Privacy API implemented)
- Official and unofficial transcript generation
- Signature block on official transcripts, set per school: the school's signature block image (signature, line, name, title) or a line with the printed name and title, plus the date
- Transcript request workflow with approval

## System Requirements

- **Moodle:** 4.4 to 5.1
- **PHP:** 8.2.0 or higher (64-bit)
- **PHP Extensions:** sodium, zlib
- **Optional:** PDFtk (for advanced PDF form filling)

## Installation

See [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md) for the production server and the update steps.

## Quick Start

1. Install plugin via ZIP upload or manual installation
2. Add your school information (Site administration → Grades → Academic Transcripts & CEU Certificates → Manage Schools)
3. Create a grading scale (or use default)
4. Add a program and upload PDF template
5. Map courses to PDF form fields
6. Students can now view and request transcripts!

## Documentation

- [Deployment Guide](docs/DEPLOYMENT.md) - Production server, backup, update and rollback steps
- [Changelog](docs/CHANGELOG.md) - Changes by version

## Support

For issues, feature requests, or questions:
- Email: support@cor4edu.com
- GitHub: https://github.com/CarCar47/moo-transcript

## License

This program is free software: you can redistribute it and/or modify it under the terms of the GNU General Public License as published by the Free Software Foundation, either version 3 of the License, or (at your option) any later version.

## Credits

Developed by COR4EDU
Built for Moodle 4.4 to 5.1 following official plugin standards
