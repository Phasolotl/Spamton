(() => {
    let csrfToken = null;

    const accountColumns = [
        ['account_id', 'ID'],
        ['account_number', 'Account'],
        ['account_type', 'Type'],
        ['currency', 'Currency'],
        ['balance', 'Balance'],
        ['status', 'Status'],
        ['created_at', 'Created']
    ];
    const transactionColumns = [
        ['transaction_id', 'ID'],
        ['transaction_type', 'Type'],
        ['amount', 'Amount'],
        ['status', 'Status'],
        ['description', 'Description'],
        ['created_at', 'Date']
    ];

    async function readResponse(response) {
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
            const message = result.error && typeof result.error.message === 'string'
                ? result.error.message
                : `The request failed (HTTP ${response.status}).`;
            throw new Error(message);
        }

        return result;
    }

    async function getRecords(endpoint) {
        const response = await fetch(endpoint, {
            credentials: 'same-origin',
            headers: { Accept: 'application/json' }
        });
        const result = await readResponse(response);
        if (!Array.isArray(result.data)) {
            throw new Error('The server returned records in an unexpected format.');
        }
        return result.data;
    }

    async function renderRecords(target, endpoint, columns, tableId) {
        const element = document.getElementById(target);
        if (!element) {
            return;
        }

        try {
            const records = await getRecords(endpoint);
            element.replaceChildren();
            if (records.length === 0) {
                element.textContent = 'No records yet.';
                return;
            }

            const wrapper = document.createElement('div');
            wrapper.className = 'tablewrap';
            const table = document.createElement('table');
            table.id = tableId;
            const header = table.createTHead().insertRow();
            for (const [, label] of columns) {
                const heading = document.createElement('th');
                heading.scope = 'col';
                heading.textContent = label;
                header.append(heading);
            }

            const body = table.createTBody();
            for (const record of records) {
                const row = body.insertRow();
                for (const [key] of columns) {
                    row.insertCell().textContent = record[key] ?? '—';
                }
            }

            wrapper.append(table);
            element.append(wrapper);
            applyHistoryFilter();
        } catch (error) {
            element.textContent = error instanceof Error
                ? `Unable to load records: ${error.message}`
                : 'Unable to load records.';
        }
    }

    function applyHistoryFilter() {
        const filter = document.querySelector('[data-filter]');
        const table = filter ? document.querySelector(filter.dataset.filter) : null;
        if (!filter || !table) {
            return;
        }

        const query = filter.value.trim().toLocaleLowerCase();
        for (const row of table.tBodies[0].rows) {
            row.hidden = !row.textContent.toLocaleLowerCase().includes(query);
        }
    }

    async function postJson(endpoint, data) {
        if (!csrfToken) {
            await getRecords(endpoint);
        }
        if (!csrfToken) {
            throw new Error('A CSRF token could not be obtained. Reload the page and try again.');
        }

        const response = await fetch(endpoint, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-Token': csrfToken
            },
            body: JSON.stringify(data)
        });
        return readResponse(response);
    }

    function showFormMessage(element, message, isError = false, transactionId = null) {
        element.replaceChildren();
        element.textContent = message;
        element.setAttribute('role', isError ? 'alert' : 'status');
        if (transactionId !== null) {
            const reference = document.createElement('span');
            reference.textContent = ` Reference: ${transactionId}.`;
            element.append(reference);
        }
    }

    function initializeAccountForm() {
        const form = document.getElementById('create-account-form');
        if (!form) {
            return;
        }

        const button = form.querySelector('button[type="submit"]');
        const message = document.getElementById('account-form-message');
        let submitting = false;

        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (submitting) {
                return;
            }

            submitting = true;
            button.disabled = true;
            const originalLabel = button.textContent;
            button.textContent = 'Opening account…';
            message.textContent = '';
            try {
                const result = await postJson('accounts.php', {
                    account_type: form.elements.account_type.value,
                    currency: form.elements.currency.value
                });
                showFormMessage(message, 'Account created successfully.');
                await renderRecords('account-list', 'accounts.php', accountColumns, 'account-table');
                form.reset();
            } catch (error) {
                showFormMessage(
                    message,
                    error instanceof Error ? error.message : 'The account could not be created.',
                    true
                );
            } finally {
                submitting = false;
                button.disabled = false;
                button.textContent = originalLabel;
            }
        });
    }

    function initializeTransactionForm() {
        const form = document.getElementById('transaction-form');
        if (!form) {
            return;
        }

        const type = document.getElementById('type');
        const source = document.getElementById('source');
        const recipientField = document.getElementById('recipient-field');
        const recipient = document.getElementById('recipient');
        const button = form.querySelector('button[type="submit"]');
        const message = document.getElementById('transaction-form-message');
        let submitting = false;

        function updateRecipientField() {
            const isTransfer = type.value === 'transfer';
            recipientField.hidden = !isTransfer;
            recipient.required = isTransfer;
            recipient.disabled = !isTransfer;
            source.name = isTransfer ? 'sender_account_id' : 'account_id';
        }

        type.addEventListener('change', updateRecipientField);
        updateRecipientField();

        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (submitting) {
                return;
            }

            submitting = true;
            button.disabled = true;
            const originalLabel = button.textContent;
            button.textContent = 'Submitting…';
            message.textContent = '';

            const transactionType = type.value;
            const data = {
                transaction_type: transactionType,
                amount: form.elements.amount.value,
                description: form.elements.description.value.trim() || null
            };
            if (transactionType === 'transfer') {
                data.sender_account_id = source.value;
                data.recipient_account_id = recipient.value;
            } else {
                data.account_id = source.value;
            }

            try {
                const result = await postJson('transaction.php', data);
                const transactionId = result.data && result.data.transaction_id;
                showFormMessage(
                    message,
                    'Transaction submitted successfully.',
                    false,
                    transactionId ?? null
                );
                await renderRecords(
                    'history-list',
                    'transaction.php',
                    transactionColumns,
                    'history-table'
                );
                form.reset();
                updateRecipientField();
            } catch (error) {
                showFormMessage(
                    message,
                    error instanceof Error ? error.message : 'The transaction could not be submitted.',
                    true
                );
            } finally {
                submitting = false;
                button.disabled = false;
                button.textContent = originalLabel;
            }
        });
    }

    document.addEventListener('DOMContentLoaded', () => {
        document.querySelector('[data-filter]')?.addEventListener('input', applyHistoryFilter);
        renderRecords('account-list', 'accounts.php', accountColumns, 'account-table');
        renderRecords('history-list', 'transaction.php', transactionColumns, 'history-table');
        initializeAccountForm();
        initializeTransactionForm();
    });
})();
