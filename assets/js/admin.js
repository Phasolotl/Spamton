(() => {
    let csrfToken = null;

    async function requestJson(url, options = {}) {
        const headers = { Accept: 'application/json', ...(options.headers || {}) };
        const response = await fetch(url, {
            ...options,
            credentials: 'same-origin',
            headers
        });
        const responseToken = response.headers.get('X-CSRF-Token');
        if (responseToken) {
            csrfToken = responseToken;
        }

        let result;
        try {
            result = await response.json();
        } catch {
            throw new Error(`The server returned an unreadable response (HTTP ${response.status}).`);
        }
        if (!result || typeof result !== 'object' || Array.isArray(result)) {
            throw new Error(`The server returned an unexpected response (HTTP ${response.status}).`);
        }
        if (!response.ok || !result.success) {
            throw new Error(
                result.error && typeof result.error.message === 'string'
                    ? result.error.message
                    : `The request failed (HTTP ${response.status}).`
            );
        }
        return result.data;
    }

    function setMessage(element, message, isError = false) {
        element.textContent = message;
        element.setAttribute('role', isError ? 'alert' : 'status');
    }

    function appendCell(row, value) {
        const cell = row.insertCell();
        cell.textContent = value === null || value === undefined || value === '' ? '—' : String(value);
        return cell;
    }

    function emptyTableRow(body, columns, message) {
        const row = body.insertRow();
        const cell = row.insertCell();
        cell.colSpan = columns;
        cell.textContent = message;
    }

    async function initializeDashboard() {
        const target = document.getElementById('admin-statistics');
        if (!target) {
            return;
        }

        const message = document.getElementById('dashboard-message');
        try {
            const stats = await requestJson('dashboard-api.php');
            for (const [key, value] of Object.entries(stats)) {
                const element = target.querySelector(`[data-stat="${key}"]`);
                if (element) {
                    element.textContent = String(value);
                }
            }
            setMessage(message, 'Dashboard statistics loaded.');
        } catch (error) {
            for (const element of target.querySelectorAll('[data-stat]')) {
                element.textContent = 'Unavailable';
            }
            setMessage(
                message,
                error instanceof Error ? `Unable to load statistics: ${error.message}` : 'Unable to load statistics.',
                true
            );
        }
    }

    function initializeCustomers() {
        const body = document.getElementById('customer-rows');
        if (!body) {
            return;
        }

        const form = document.getElementById('customer-search-form');
        const search = document.getElementById('customer-search');
        const message = document.getElementById('customer-message');
        const details = document.getElementById('customer-details');
        const previous = document.getElementById('customer-previous');
        const next = document.getElementById('customer-next');
        const pageLabel = document.getElementById('customer-page');
        let page = 1;
        let pages = 0;
        let loading = false;
        let selectedCustomerId = null;

        async function showCustomer(userId) {
            selectedCustomerId = String(userId);
            details.hidden = false;
            details.textContent = 'Loading customer details…';
            try {
                const query = new URLSearchParams({ user_id: userId });
                const customer = await requestJson(`customer-api.php?${query}`);
                details.replaceChildren();

                const title = document.createElement('h2');
                title.textContent = `Customer ${customer.user_id}: ${customer.username}`;
                details.append(title);
                const profile = document.createElement('dl');
                for (const [label, value] of [
                    ['Email', customer.email],
                    ['Role', customer.role_name],
                    ['Login status', customer.status],
                    ['Name', [customer.first_name, customer.last_name].filter(Boolean).join(' ')],
                    ['Phone', customer.phone],
                    ['Registered', customer.created_at]
                ]) {
                    const term = document.createElement('dt');
                    term.textContent = label;
                    const description = document.createElement('dd');
                    description.textContent = value || '—';
                    profile.append(term, description);
                }
                details.append(profile);

                const heading = document.createElement('h3');
                heading.textContent = 'Associated bank accounts';
                details.append(heading);
                if (!Array.isArray(customer.accounts) || customer.accounts.length === 0) {
                    const empty = document.createElement('p');
                    empty.textContent = 'No bank accounts are associated with this customer.';
                    details.append(empty);
                    return;
                }

                const wrapper = document.createElement('div');
                wrapper.className = 'tablewrap';
                const table = document.createElement('table');
                const head = table.createTHead().insertRow();
                for (const label of ['Account ID', 'Account number', 'Type', 'Balance', 'Status', 'Created']) {
                    const cell = document.createElement('th');
                    cell.scope = 'col';
                    cell.textContent = label;
                    head.append(cell);
                }
                const accountBody = table.createTBody();
                for (const account of customer.accounts) {
                    const row = accountBody.insertRow();
                    appendCell(row, account.account_id);
                    appendCell(row, account.account_number);
                    appendCell(row, account.account_type);
                    appendCell(row, `${account.currency} ${account.balance}`);
                    appendCell(row, account.status);
                    appendCell(row, account.created_at);
                }
                wrapper.append(table);
                details.append(wrapper);
            } catch (error) {
                details.textContent = error instanceof Error
                    ? `Unable to load customer details: ${error.message}`
                    : 'Unable to load customer details.';
            }
        }

        async function changeStatus(userId, status, button) {
            button.disabled = true;
            try {
                if (!csrfToken) {
                    throw new Error('A CSRF token is unavailable. Reload the page and try again.');
                }
                const query = new URLSearchParams({ user_id: userId });
                await requestJson(`customer-api.php?${query}`, {
                    method: 'PATCH',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-Token': csrfToken
                    },
                    body: JSON.stringify({ status })
                });
                setMessage(message, `Customer ${userId} login access is now ${status}.`);
                await loadCustomers();
                if (selectedCustomerId === String(userId)) {
                    await showCustomer(userId);
                }
                if (message.getAttribute('role') !== 'alert') {
                    setMessage(message, `Customer ${userId} login access is now ${status}.`);
                }
            } catch (error) {
                setMessage(
                    message,
                    error instanceof Error ? `Unable to update customer: ${error.message}` : 'Unable to update customer.',
                    true
                );
                button.disabled = false;
            }
        }

        async function loadCustomers() {
            if (loading) {
                return;
            }
            loading = true;
            body.replaceChildren();
            emptyTableRow(body, 6, 'Loading customers…');
            form.querySelector('button[type="submit"]').disabled = true;
            previous.disabled = true;
            next.disabled = true;

            try {
                const query = new URLSearchParams({
                    search: search.value.trim(),
                    page: String(page)
                });
                const data = await requestJson(`customer-api.php?${query}`);
                if (!Array.isArray(data.records) || !data.pagination) {
                    throw new Error('The server returned customers in an unexpected format.');
                }
                body.replaceChildren();
                if (data.records.length === 0) {
                    emptyTableRow(body, 6, 'No customers found.');
                }
                for (const customer of data.records) {
                    const row = body.insertRow();
                    appendCell(row, customer.user_id);
                    appendCell(row, customer.username);
                    appendCell(row, customer.email);
                    appendCell(row, customer.role_name);
                    appendCell(row, customer.status);
                    const actions = row.insertCell();

                    const detailButton = document.createElement('button');
                    detailButton.type = 'button';
                    detailButton.className = 'secondary';
                    detailButton.textContent = 'View details';
                    detailButton.addEventListener('click', () => showCustomer(customer.user_id));
                    actions.append(detailButton);

                    if (customer.status === 'active' || customer.status === 'deactivated') {
                        const statusButton = document.createElement('button');
                        statusButton.type = 'button';
                        statusButton.textContent = customer.status === 'active' ? 'Deactivate' : 'Reactivate';
                        statusButton.addEventListener('click', () => changeStatus(
                            customer.user_id,
                            customer.status === 'active' ? 'deactivated' : 'active',
                            statusButton
                        ));
                        actions.append(statusButton);
                    }
                }

                page = data.pagination.page;
                pages = data.pagination.pages;
                pageLabel.textContent = `Page ${page} of ${pages}`;
                previous.disabled = page <= 1;
                next.disabled = pages === 0 || page >= pages;
                setMessage(message, `${data.pagination.total} customer(s) found.`);
            } catch (error) {
                body.replaceChildren();
                emptyTableRow(body, 6, 'Customer records could not be loaded.');
                setMessage(
                    message,
                    error instanceof Error ? `Unable to load customers: ${error.message}` : 'Unable to load customers.',
                    true
                );
            } finally {
                loading = false;
                form.querySelector('button[type="submit"]').disabled = false;
            }
        }

        form.addEventListener('submit', (event) => {
            event.preventDefault();
            page = 1;
            loadCustomers();
        });
        previous.addEventListener('click', () => {
            if (page > 1) {
                page -= 1;
                loadCustomers();
            }
        });
        next.addEventListener('click', () => {
            if (page < pages) {
                page += 1;
                loadCustomers();
            }
        });
        loadCustomers();
    }

    function initializeTransactions() {
        const body = document.getElementById('transaction-rows');
        if (!body) {
            return;
        }

        const form = document.getElementById('transaction-filter-form');
        const message = document.getElementById('transaction-message');
        const details = document.getElementById('transaction-details');
        const previous = document.getElementById('transaction-previous');
        const next = document.getElementById('transaction-next');
        const pageLabel = document.getElementById('transaction-page');
        let page = 1;
        let pages = 0;
        let loading = false;

        async function showTransaction(transactionId) {
            details.hidden = false;
            details.textContent = 'Loading transaction details and ledger entries…';
            try {
                const query = new URLSearchParams({ transaction_id: transactionId });
                const transaction = await requestJson(`transaction-api.php?${query}`);
                details.replaceChildren();
                const heading = document.createElement('h2');
                heading.textContent = `Transaction ${transaction.transaction_id}`;
                details.append(heading);

                const summary = document.createElement('dl');
                for (const [label, value] of [
                    ['Initiated by', `${transaction.initiated_by_username} (user ${transaction.initiated_by})`],
                    ['Type', transaction.transaction_type],
                    ['Amount', transaction.amount],
                    ['Status', transaction.status],
                    ['Description', transaction.description],
                    ['Created', transaction.created_at]
                ]) {
                    const term = document.createElement('dt');
                    term.textContent = label;
                    const description = document.createElement('dd');
                    description.textContent = value || '—';
                    summary.append(term, description);
                }
                details.append(summary);

                const ledgerHeading = document.createElement('h3');
                ledgerHeading.textContent = 'Ledger entries';
                details.append(ledgerHeading);
                const entries = transaction.entries;
                if (!Array.isArray(entries) || entries.length === 0) {
                    const empty = document.createElement('p');
                    empty.textContent = 'No ledger entries are associated with this transaction.';
                    details.append(empty);
                    return;
                }

                const wrapper = document.createElement('div');
                wrapper.className = 'tablewrap';
                const table = document.createElement('table');
                const head = table.createTHead().insertRow();
                for (const label of ['Entry ID', 'Account ID', 'Account number', 'Type', 'Amount', 'Created']) {
                    const cell = document.createElement('th');
                    cell.scope = 'col';
                    cell.textContent = label;
                    head.append(cell);
                }
                const entryBody = table.createTBody();
                for (const entry of entries) {
                    const row = entryBody.insertRow();
                    appendCell(row, entry.entry_id);
                    appendCell(row, entry.account_id);
                    appendCell(row, entry.account_number);
                    appendCell(row, entry.entry_type);
                    appendCell(row, `${entry.currency} ${entry.amount}`);
                    appendCell(row, entry.created_at);
                }
                wrapper.append(table);
                details.append(wrapper);
            } catch (error) {
                details.textContent = error instanceof Error
                    ? `Unable to load transaction details: ${error.message}`
                    : 'Unable to load transaction details.';
            }
        }

        async function loadTransactions() {
            if (loading) {
                return;
            }
            loading = true;
            body.replaceChildren();
            emptyTableRow(body, 7, 'Loading transactions…');
            form.querySelector('button[type="submit"]').disabled = true;
            previous.disabled = true;
            next.disabled = true;
            try {
                const query = new URLSearchParams({
                    type: form.elements.type.value,
                    status: form.elements.status.value,
                    page: String(page)
                });
                const data = await requestJson(`transaction-api.php?${query}`);
                if (!Array.isArray(data.records) || !data.pagination) {
                    throw new Error('The server returned transactions in an unexpected format.');
                }
                body.replaceChildren();
                if (data.records.length === 0) {
                    emptyTableRow(body, 7, 'No transactions found.');
                }
                for (const transaction of data.records) {
                    const row = body.insertRow();
                    appendCell(row, transaction.transaction_id);
                    appendCell(row, `${transaction.initiated_by_username} (${transaction.initiated_by})`);
                    appendCell(row, transaction.transaction_type);
                    appendCell(row, transaction.amount);
                    appendCell(row, transaction.status);
                    appendCell(row, transaction.created_at);
                    const action = row.insertCell();
                    const button = document.createElement('button');
                    button.type = 'button';
                    button.className = 'secondary';
                    button.textContent = 'View details';
                    button.addEventListener('click', () => showTransaction(transaction.transaction_id));
                    action.append(button);
                }

                page = data.pagination.page;
                pages = data.pagination.pages;
                pageLabel.textContent = `Page ${page} of ${pages}`;
                previous.disabled = page <= 1;
                next.disabled = pages === 0 || page >= pages;
                setMessage(message, `${data.pagination.total} transaction(s) found.`);
            } catch (error) {
                body.replaceChildren();
                emptyTableRow(body, 7, 'Transaction records could not be loaded.');
                setMessage(
                    message,
                    error instanceof Error
                        ? `Unable to load transactions: ${error.message}`
                        : 'Unable to load transactions.',
                    true
                );
            } finally {
                loading = false;
                form.querySelector('button[type="submit"]').disabled = false;
            }
        }

        form.addEventListener('submit', (event) => {
            event.preventDefault();
            page = 1;
            loadTransactions();
        });
        previous.addEventListener('click', () => {
            if (page > 1) {
                page -= 1;
                loadTransactions();
            }
        });
        next.addEventListener('click', () => {
            if (page < pages) {
                page += 1;
                loadTransactions();
            }
        });
        loadTransactions();
    }

    document.addEventListener('DOMContentLoaded', () => {
        initializeDashboard();
        initializeCustomers();
        initializeTransactions();
    });
})();
