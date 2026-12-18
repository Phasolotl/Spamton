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
    const HISTORY_PAGE_SIZE = 50;
    let historyOffset = 0;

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

    async function renderRecords(target, endpoint, columns, tableId, rowAction = null, maxRows = Infinity) {
        const element = document.getElementById(target);
        if (!element) {
            return null;
        }

        try {
            const records = await getRecords(endpoint);
            element.replaceChildren();
            if (records.length === 0) {
                element.textContent = 'No records yet.';
                return { count: 0, hasMore: false };
            }
            const visibleRecords = records.slice(0, maxRows);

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
            if (rowAction) {
                const heading = document.createElement('th');
                heading.scope = 'col';
                heading.textContent = 'Actions';
                header.append(heading);
            }

            const body = table.createTBody();
            for (const record of visibleRecords) {
                const row = body.insertRow();
                for (const [key] of columns) {
                    row.insertCell().textContent = record[key] ?? '—';
                }
                if (rowAction) {
                    const actionCell = row.insertCell();
                    const action = rowAction(record);
                    if (action) {
                        actionCell.append(action);
                    }
                }
            }

            wrapper.append(table);
            element.append(wrapper);
            applyHistoryFilter();
            return {
                count: visibleRecords.length,
                hasMore: records.length > visibleRecords.length
            };
        } catch (error) {
            element.textContent = error instanceof Error
                ? `Unable to load records: ${error.message}`
                : 'Unable to load records.';
            return null;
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

    async function sendJson(endpoint, method, data) {
        if (!csrfToken) {
            await getRecords(endpoint);
        }
        if (!csrfToken) {
            throw new Error('A CSRF token could not be obtained. Reload the page and try again.');
        }

        const response = await fetch(endpoint, {
            method,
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

    function postJson(endpoint, data) {
        return sendJson(endpoint, 'POST', data);
    }

    function patchJson(endpoint, data) {
        return sendJson(endpoint, 'PATCH', data);
    }

    function accountRowAction(account) {
        if (account.status !== 'active') {
            return null;
        }

        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'secondary';
        button.textContent = 'Deactivate';
        button.dataset.deactivateAccount = String(account.account_id);
        button.setAttribute('aria-label', `Deactivate account ${account.account_number}`);
        return button;
    }

    function initializeAccountActions() {
        const list = document.getElementById('account-list');
        const message = document.getElementById('account-list-message');
        if (!list || !message) {
            return;
        }

        list.addEventListener('click', async (event) => {
            const button = event.target.closest('button[data-deactivate-account]');
            if (!button || button.disabled) {
                return;
            }
            if (!window.confirm('Deactivate this account? It will no longer be available for transactions.')) {
                return;
            }

            button.disabled = true;
            message.textContent = '';
            try {
                await patchJson(
                    `accounts.php?account_id=${encodeURIComponent(button.dataset.deactivateAccount)}`,
                    { status: 'deactivated' }
                );
                message.setAttribute('role', 'status');
                message.textContent = 'Account deactivated.';
                await renderRecords('account-list', 'accounts.php', accountColumns, 'account-table', accountRowAction);
            } catch (error) {
                message.textContent = error instanceof Error
                    ? error.message
                    : 'The account could not be deactivated.';
                message.setAttribute('role', 'alert');
            } finally {
                if (button.isConnected) {
                    button.disabled = false;
                }
            }
        });
    }

    async function loadHistory() {
        const pagination = document.getElementById('history-pagination');
        if (!pagination) {
            return renderRecords('history-list', 'transaction.php', transactionColumns, 'history-table');
        }

        const pageLabel = document.getElementById('history-page');
        const previous = document.getElementById('history-previous');
        const next = document.getElementById('history-next');
        const page = await renderRecords(
            'history-list',
            `transaction.php?limit=${HISTORY_PAGE_SIZE + 1}&offset=${historyOffset}`,
            transactionColumns,
            'history-table',
            null,
            HISTORY_PAGE_SIZE
        );
        if (page === null) {
            pageLabel.textContent = 'History could not be loaded.';
            previous.disabled = true;
            next.disabled = true;
            return null;
        }

        previous.disabled = historyOffset === 0;
        next.disabled = !page.hasMore;
        pageLabel.textContent = page.count === 0
            ? 'No transactions'
            : `Showing ${historyOffset + 1}–${historyOffset + page.count}`;
        return page;
    }

    function createIdempotencyKey() {
        if (!window.crypto || typeof window.crypto.getRandomValues !== 'function') {
            throw new Error('Secure transaction submission is unavailable in this browser.');
        }

        const bytes = new Uint8Array(32);
        window.crypto.getRandomValues(bytes);
        return Array.from(bytes, (byte) => byte.toString(16).padStart(2, '0')).join('');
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
                await renderRecords(
                    'account-list',
                    'accounts.php',
                    accountColumns,
                    'account-table',
                    accountRowAction
                );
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
        let pendingRequest = null;

        function updateRecipientField() {
            const isTransfer = type.value === 'transfer';
            recipientField.hidden = !isTransfer;
            recipient.required = isTransfer;
            recipient.disabled = !isTransfer;
            source.name = isTransfer ? 'sender_account_id' : 'account_id';
        }

        type.addEventListener('change', updateRecipientField);
        updateRecipientField();

        (async () => {
            try {
                const accounts = await getRecords('accounts.php');
                const activeAccounts = accounts.filter((account) => account.status === 'active');
                source.replaceChildren();
                const placeholder = document.createElement('option');
                placeholder.value = '';
                placeholder.textContent = activeAccounts.length > 0
                    ? 'Select an account'
                    : 'No active accounts available';
                source.append(placeholder);

                for (const account of activeAccounts) {
                    const option = document.createElement('option');
                    option.value = String(account.account_id);
                    option.textContent = `${account.account_number} · ${account.account_type} · ${account.currency}`;
                    source.append(option);
                }

                if (activeAccounts.length === 0) {
                    showFormMessage(message, 'Open an active account before submitting a transaction.', true);
                }
            } catch (error) {
                source.replaceChildren();
                const option = document.createElement('option');
                option.value = '';
                option.textContent = 'Accounts could not be loaded';
                source.append(option);
                showFormMessage(
                    message,
                    error instanceof Error ? error.message : 'Your accounts could not be loaded.',
                    true
                );
            }
        })();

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
                const fingerprint = JSON.stringify(data);
                if (pendingRequest === null || pendingRequest.fingerprint !== fingerprint) {
                    pendingRequest = {
                        fingerprint,
                        key: createIdempotencyKey()
                    };
                }
                data.idempotency_key = pendingRequest.key;
                const result = await postJson('transaction.php', data);
                pendingRequest = null;
                const transactionId = result.data && result.data.transaction_id;
                showFormMessage(
                    message,
                    'Transaction submitted successfully.',
                    false,
                    transactionId ?? null
                );
                await loadHistory();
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
        renderRecords('account-list', 'accounts.php', accountColumns, 'account-table', accountRowAction);
        initializeAccountActions();
        loadHistory();
        initializeAccountForm();
        initializeTransactionForm();

        document.getElementById('history-previous')?.addEventListener('click', () => {
            historyOffset = Math.max(0, historyOffset - HISTORY_PAGE_SIZE);
            loadHistory();
        });
        document.getElementById('history-next')?.addEventListener('click', () => {
            historyOffset += HISTORY_PAGE_SIZE;
            loadHistory();
        });
    });
})();
