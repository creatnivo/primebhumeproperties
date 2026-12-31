# Prime Bhume Properties

Run npm ci and npm run dev. For production run npm run build then npm start.

Set NEXT_PUBLIC_WHATSAPP in .env.local to the company WhatsApp number including country code, digits only. Restart or rebuild. Company phone and WhatsApp links stay hidden until configured.

Enquiries append to .private/enquiries.jsonl on the server. Use a persistent writable volume with restricted access. Replace file storage with a database for serverless deployment. Locally no email is sent. Add a data retention policy before public launch.

Listings in app/listings.js are manually sourced project references. Confirm availability, prices and representation before publishing. Contact sources:
https://www.casagrand.co.in/contact-us/
https://www.radiancerealty.in/contact-us/

Illustrative Unsplash images in file order:
https://images.unsplash.com/photo-1613490493576-7fde63acd811
https://images.unsplash.com/photo-1600596542815-ffad4c1539a9
https://images.unsplash.com/photo-1545324418-cc1a3fa10c00
https://images.unsplash.com/photo-1600607687920-4e2a09cf159d
https://images.unsplash.com/photo-1600047509807-ba8f99d2cdde
https://images.unsplash.com/photo-1460317442991-0ec209397118
https://images.unsplash.com/photo-1600585154340-be6161a56a0c

## Shared hosting
Develop on dev and open a pull request into master. GitHub Actions tests both builds and publishes master via FTPS. Set FTP_SERVER, FTP_USERNAME and FTP_PASSWORD in the production environment or repository secrets. Set the FTP_DEPLOY_DIR variable to the exact destination relative to the login. Use ./ only for an account restricted to the site folder, ./primebhumeproperties.com/ for a login rooted at public_html, or ./public_html/primebhumeproperties.com/ for a home-directory login. The FTP server must support explicit FTPS with a trusted certificate. Set NEXT_PUBLIC_WHATSAPP as a repository variable.
Run node shared.cjs to build a standalone upload under .shared/. PHP 8 with write access to the parent of the document root is required. Shared-host enquiries are saved in .primebhume-private/enquiries.jsonl there and emailed as a branded HTML message via PHP mail() to rajeshkumarb1@gmail.com with Cc and Reply-To set to the visitor's email (MAIL_TO at the top of hosting/enquiry.php). Fields are sanitized server-side: control characters and HTML tags are stripped, the email must be a single plain address, the property must match a listing name, and every value is HTML-escaped in the email. Spam controls: hidden honeypot field, 3-second minimum fill time, same-origin check, link rejection, and rate limits of 3 per 10 minutes and 10 per day per IP plus 100 per day in total. The Node API is for local or Node hosting only.
