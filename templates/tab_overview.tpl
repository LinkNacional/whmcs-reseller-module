{if $error != ''}
    <div class="alert alert-danger">{$error|escape:'html'}</div>
{else}
    {assign var=statusLower value=$serverDetail['status']|lower}

    <h5 class="rs-section-title">Configuration &amp; Status</h5>
    <dl class="rs-dl">
        <div><dt>Server Name</dt><dd>{$serverDetail['serverLabel']|escape:'html'}</dd></div>
        <div><dt>Data Center</dt><dd>{$serverDetail['dataCenterLabel']|escape:'html'}</dd></div>
        <div><dt>Status</dt><dd>
            {if $statusLower == 'online' || $statusLower == 'active'}
                <span class="badge badge-success">{$serverDetail['status']|escape:'html'}</span>
            {elseif $statusLower == 'offline'}
                <span class="badge badge-danger">{$serverDetail['status']|escape:'html'}</span>
            {else}
                <span class="badge badge-secondary">{$serverDetail['status']|escape:'html'}</span>
            {/if}
        </dd></div>
        <div><dt>Processor</dt><dd>{$serverDetail['cpuName']|escape:'html'}</dd></div>
        <div><dt>Memory</dt><dd>{$serverDetail['memorySize']|escape:'html'} {$serverDetail['memoryType']|escape:'html'}</dd></div>
        {if $serverDetail['hardDrive1']}<div><dt>Hard Drive 1</dt><dd>{$serverDetail['hardDrive1']|escape:'html'}</dd></div>{/if}
        {if $serverDetail['hardDrive2']}<div><dt>Hard Drive 2</dt><dd>{$serverDetail['hardDrive2']|escape:'html'}</dd></div>{/if}
        {if $serverDetail['hardDrive3']}<div><dt>Hard Drive 3</dt><dd>{$serverDetail['hardDrive3']|escape:'html'}</dd></div>{/if}
        {if $serverDetail['hardDrive4']}<div><dt>Hard Drive 4</dt><dd>{$serverDetail['hardDrive4']|escape:'html'}</dd></div>{/if}
        <div><dt>RAID</dt><dd>{$serverDetail['raidName']|escape:'html'}</dd></div>
        <div><dt>Primary NIC</dt><dd>{$serverDetail['primaryNIC']|escape:'html'}</dd></div>
        <div><dt>Port Speed</dt><dd>{$serverDetail['portSpeed']|escape:'html'}</dd></div>
        {if $serverDetail['serverMac']}
            <div><dt>Server MAC</dt><dd>{$serverDetail['serverMac']|escape:'html'}</dd></div>
        {/if}
    </dl>

    <h5 class="rs-section-title">OS &amp; Login Credentials</h5>
    <dl class="rs-dl">
        <div><dt>Operating System</dt><dd>
            {$serverDetail['operatingSystem']|escape:'html'}
            <button type="button" class="btn btn-default btn-sm ml-2" data-rs-tab="os"
                    onclick="RSPanel.loadTab('os');"><i class="fas fa-sync-alt"></i> Re-Install</button>
        </dd></div>
        <div><dt>Username</dt><dd>{$serverDetail['username']|escape:'html'}</dd></div>
        <div><dt>Password</dt><dd><span id="rsPasswordValue" data-loaded="0">••••••••</span> <button type="button" class="btn btn-default btn-sm ml-2" id="rsShowPassword">Show</button></dd></div>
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
                        <td>{$item.ipDescription|escape:'html'}</td>
                        <td>{$item.ipGateway|escape:'html'}</td>
                        <td>{$item.ipSubnet|escape:'html'}</td>
                        <td>{if $item.customMac}{$item.customMac|escape:'html'}{else}<span class="text-muted">—</span>{/if}</td>
                        <td class="text-center">
                            <button type="button" class="btn btn-default btn-sm rs-edit-mac"
                                    data-ip="{$item.ipDescription|escape:'html'}"
                                    data-custommac="{$item.customMac|escape:'html'}"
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
