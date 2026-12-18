async function renderRecords(target, endpoint, columns, id) {
    const el=document.getElementById(target);
    if(!el)return;
    try {
        const response=await fetch(endpoint, {
            credentials:'same-origin',headers: {
                Accept:'application/json'
            }
        });
        const result=await response.json();
        if(!response.ok||!result.success||!Array.isArray(result.data))throw new Error('Records unavailable.');
        el.replaceChildren();
        if(!result.data.length) {
            el.textContent='No records yet.';
            return;
        }
        const wrap=document.createElement('div');
        wrap.className='tablewrap';
        const table=document.createElement('table');
        table.id=id;
        const header=table.createTHead().insertRow();
        for(const [key,label] of columns) {
            const th=document.createElement('th');
            th.textContent=label;
            header.append(th);
        }
        const body=table.createTBody();
        for(const record of result.data) {
            const row=body.insertRow();
            for(const [key] of columns) {
                row.insertCell().textContent=record[key]??'—';
            }
        }
        wrap.append(table);
        el.append(wrap);
    }
    catch(error) {
        el.textContent='Unable to load records. Check your session and database connection.';
    }
}
renderRecords('account-list','accounts.php',[['account_id','ID'],['account_number','Account'],['account_type','Type'],['currency','Currency'],['balance','Balance'],['status','Status']],'account-table');
renderRecords('history-list','transaction.php',[['transaction_id','ID'],['transaction_type','Type'],['amount','Amount'],['status','Status'],['created_at','Date']],'history-table');
