ALTER TABLE transactions
    ADD COLUMN idempotency_key CHAR(64) NULL,
    ADD COLUMN request_hash CHAR(64) NULL,
    ADD UNIQUE INDEX uq_transactions_idempotency (initiated_by, idempotency_key);
