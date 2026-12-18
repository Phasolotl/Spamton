create table roles (
    role_id int auto_increment not null primary key,
    role_name varchar(50) not null unique
);

create table permissions (
    permission_id int auto_increment not null primary key,
    permission_name varchar(50) not null unique
);

create table users (
    user_id int auto_increment not null primary key,
    role_id int not null,
    username varchar(50) not null unique,
    email varchar(255) not null unique,
    password_hash varchar(255) not null,
    status varchar(20) not null
        check (status in ('active', 'deactivated', 'suspended')),
    created_at timestamp default current_timestamp not null,
    updated_at timestamp default current_timestamp
        on update current_timestamp not null,

    foreign key (role_id)
        references roles(role_id)
        on delete restrict
);

create table role_permissions (
    role_id int not null,
    permission_id int not null,

    primary key (role_id, permission_id),
    foreign key (role_id)
        references roles(role_id)
        on delete cascade,
    foreign key (permission_id)
        references permissions(permission_id)
        on delete cascade
);

create table customers (
    customer_id int auto_increment not null primary key,
    user_id int not null unique,
    first_name varchar(50) not null,
    last_name varchar(50) not null,
    phone varchar(20),
    created_at timestamp default current_timestamp not null,
    updated_at timestamp default current_timestamp
        on update current_timestamp not null,

    foreign key (user_id)
        references users(user_id)
        on delete restrict
);

create table accounts (
    account_id int auto_increment not null primary key,
    customer_id int not null,
    account_number varchar(50) not null unique,
    account_type varchar(50) not null
        check (account_type in ('checking', 'savings', 'fixed_deposit')),
    currency varchar(3) not null,
    balance decimal(18, 2) not null
        check (balance >= 0),
    status varchar(20) not null
        check (status in ('active', 'deactivated', 'suspended')),
    created_at timestamp default current_timestamp not null,

    foreign key (customer_id)
        references customers(customer_id)
        on delete restrict
);

create table transactions (
    transaction_id int auto_increment not null primary key,
    initiated_by int not null,
    amount decimal(18, 2) not null
        check (amount > 0),
    transaction_type varchar(20) not null
        check (transaction_type in ('deposit', 'withdrawal', 'payment', 'transfer')),
    status varchar(20) not null
        check (status in ('pending', 'cancelled', 'completed')),
    description text,
    created_at timestamp default current_timestamp not null,
    idempotency_key char(64) null,
    request_hash char(64) null,

    foreign key (initiated_by)
        references users(user_id)
        on delete restrict,
    unique key uq_transactions_idempotency (initiated_by, idempotency_key)
);

create table staff (
    staff_id int auto_increment not null primary key,
    user_id int not null unique,
    first_name varchar(50) not null,
    last_name varchar(50) not null,
    position varchar(50) not null,
    hire_date date not null,

    foreign key (user_id)
        references users(user_id)
        on delete restrict
);

create table transaction_entries (
    entry_id int auto_increment not null primary key,
    transaction_id int not null,
    account_id int not null,
    amount decimal(18, 2) not null
        check (amount > 0),
    entry_type varchar(20) not null
        check (entry_type in ('debit', 'credit')),
    created_at timestamp default current_timestamp not null,

    foreign key (transaction_id)
        references transactions(transaction_id)
        on delete restrict,
    foreign key (account_id)
        references accounts(account_id)
        on delete restrict
);

CREATE INDEX idx_entries_account_created
    ON transaction_entries(account_id, created_at);
