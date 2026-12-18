# Banking frontend scripts

`banking-read.js` renders account and transaction records using DOM nodes and `textContent`, using the field names returned by the existing models. It retrieves the CSRF token from the authenticated API GET response and includes that token and `credentials: 'same-origin'` on JSON POST requests. It also handles account creation, all supported transaction types, in-flight duplicate-submit prevention, and filtering of loaded transaction history.

Pages that render account lists, transaction history, or transaction forms load this script with `defer`.
