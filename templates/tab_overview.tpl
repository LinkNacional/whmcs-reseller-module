{if $error != ''}
    <div class="alert alert-danger">{$error}</div>
{else}
    {assign var=statusLower value=$serverDetail['status']|lower}

    <h5 class="rs-section-title">Configuration &amp; Status</h5>
    <dl class="rs-dl">
        <div><dt>Server Name</dt><dd>{$serverDetail['serverLabel']}</dd></div>
        <div><dt>Data Center</dt><dd>{$serverDetail['dataCenterLabel']}</dd></div>
        <div><dt>Status</dt><dd>
            {if $statusLower == 'online' || $statusLower == 'active'}
                <span class="badge badge-success">{$serverDetail['status']}</span>
            {elseif $statusLower == 'offline'}
                <span class="badge badge-danger">{$serverDetail['status']}</span>
            {else}
                <span class="badge badge-secondary">{$serverDetail['status']}</span>
            {/if}
        </dd></div>
        <div><dt>Processor</dt><dd>{$serverDetail['cpuName']}</dd></div>
        <div><dt>Memory</dt><dd>{$serverDetail['memorySize']} {$serverDetail['memoryType']}</dd></div>
        {if $serverDetail['hardDrive1']}<div><dt>Hard Drive 1</dt><dd>{$serverDetail['hardDrive1']}</dd></div>{/if}
        {if $serverDetail['hardDrive2']}<div><dt>Hard Drive 2</dt><dd>{$serverDetail['hardDrive2']}</dd></div>{/if}
        {if $serverDetail['hardDrive3']}<div><dt>Hard Drive 3</dt><dd>{$serverDetail['hardDrive3']}</dd></div>{/if}
        {if $serverDetail['hardDrive4']}<div><dt>Hard Drive 4</dt><dd>{$serverDetail['hardDrive4']}</dd></div>{/if}
        <div><dt>RAID</dt><dd>{$serverDetail['raidName']}</dd></div>
        <div><dt>Primary NIC</dt><dd>{$serverDetail['primaryNIC']}</dd></div>
        <div><dt>Port Speed</dt><dd>{$serverDetail['portSpeed']}</dd></div>
        {if $serverDetail['serverMac']}
            <div><dt>Server MAC</dt><dd>{$serverDetail['serverMac']}</dd></div>
        {/if}
    </dl>

    <h5 class="rs-section-title">OS &amp; Login Credentials</h5>
    <dl class="rs-dl">
        <div><dt>Operating System</dt><dd>
            {$serverDetail['operatingSystem']}
            <button type="button" class="btn btn-default btn-sm ml-2" data-rs-tab="os"
                    onclick="RSPanel.loadTab('os');"><i class="fas fa-sync-alt"></i> Re-Install</button>
        </dd></div>
        <div><dt>Username</dt><dd>{$serverDetail['username']}</dd></div>
        <div><dt>Password</dt><dd>{$serverDetail['password']}</dd></div>
    </dl>

    {if count($ipAddressList) > 0}
        <h5 class="rs-section-title">IP Addresses <span class="badge badge-secondary">{count($ipAddressList)}</span></h5>
        <table class="table table-list">
            <thead>
                <tr>
                    <th>#</th><th>IP</th><th>Gateway</th><th>Subnet</th><th>Custom MAC</th>
                    <th class="text-center">Actions</th>
                </tr>
            </thead>
            <tbody>
                {foreach from=$ipAddressList key=key item=item}
                    <tr>
                        <td>{$key + 1}</td>
                        <td>{$item.ipDescription}</td>
                        <td>{$item.ipGateway}</td>
                        <td>{$item.ipSubnet}</td>
                        <td>{if $item.customMac}{$item.customMac}{else}<span class="text-muted">—</span>{/if}</td>
                        <td class="text-center">
                            <button type="button" class="btn btn-default btn-sm rs-edit-mac"
                                    data-ip="{$item.ipDescription}"
                                    data-custommac="{$item.customMac}"
                                    data-hasservermac="{if $serverDetail['serverMac']}1{else}0{/if}">
                                <i class="fas fa-pencil-alt"></i> Edit MAC
                            </button>
                        </td>
                    </tr>
                {/foreach}
            </tbody>
        </table>
    {/if}
{/if}
