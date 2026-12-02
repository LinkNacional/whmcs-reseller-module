{if $error != ''}
    <div class="alert alert-danger">{$error|escape:'html'}</div>
{elseif $isInstalling == true}
    <div class="alert alert-info">
        <i class="fas fa-spinner fa-spin"></i> An OS installation is currently in progress.
    </div>
    <dl class="rs-dl">
        <div><dt>Server Name</dt><dd>{$serverDetail['serverLabel']|escape:'html'}</dd></div>
        <div><dt>Status</dt><dd>{$installationStatus|escape:'html'}</dd></div>
    </dl>
    <div class="rs-actions mt-3">
        <button type="button" id="btnRefreshOS" class="btn btn-default">
            <i class="fas fa-sync-alt"></i> Refresh Status</button>
        <button type="button" id="btnCancelInstall" class="btn btn-danger">
            <i class="fas fa-times"></i> Cancel Install</button>
    </div>
{else}
    <div class="alert alert-warning">
        <i class="fas fa-exclamation-triangle"></i> This process will wipe all of the data on this server.
    </div>
    <form id="frmInstallOS" method="post" action="">
        <dl class="rs-dl">
            <div><dt>Server Name</dt><dd>{$serverDetail['serverLabel']|escape:'html'}</dd></div>
            <div><dt>IP Block</dt><dd>
                <select class="form-control" name="serverIPBlock" id="serverIPBlock" style="max-width:320px;">
                    {foreach from=$ipAddressData key=key item=item}
                        <option value="{$key}">{$key}</option>
                    {/foreach}
                </select>
            </dd></div>
            <div><dt>Gateway</dt><dd>
                <input type="text" class="form-control" name="serverGateway" id="serverGateway" style="max-width:320px;" readonly>
            </dd></div>
            <div><dt>Netmask</dt><dd>
                <input type="text" class="form-control" name="serverNetmask" id="serverNetmask" style="max-width:320px;" readonly>
            </dd></div>
            <div><dt>Server IP</dt><dd>
                <select class="form-control" name="serverIP" id="serverIP" style="max-width:320px;">
                    {foreach from=$ipAddressData key=key item=item}
                        {foreach from=$item.ips item=ip}
                            <option style="display:none;" value="{$ip|escape:'html'}" data-ipblock="{$key}">{$ip|escape:'html'}</option>
                        {/foreach}
                    {/foreach}
                </select>
            </dd></div>
            <div><dt>License Key <span class="text-muted">(optional)</span></dt><dd>
                <input type="text" class="form-control" name="licenseKey" value="" style="max-width:320px;">
            </dd></div>
            <div><dt>OS to Install</dt><dd>
                <select id="operatingSystemId" class="form-control" name="operatingSystemId" style="max-width:320px;">
                    <option value="">--Please Select--</option>
                    {foreach from=$compitableOS item=os}
                        <option value="{$os.operatingSystemId}">{$os.osLabel|escape:'html'}</option>
                    {/foreach}
                </select>
            </dd></div>
            <div><dt>Partitioning Scheme</dt><dd>
                <select id="partitioningSchemeId" class="form-control" name="partitioningSchemeId" style="max-width:320px;" disabled>
                    <option value="">--Please Select--</option>
                </select>
            </dd></div>
        </dl>
        <div class="rs-actions mt-3">
            <button id="btnInstallOS" type="submit" class="btn btn-primary">
                <i class="fas fa-download"></i> Install OS</button>
        </div>
    </form>
    <script type="text/javascript">
        window.RSPanel = window.RSPanel || {};
        window.RSPanel.tabData = {ldelim}ipAddressData: {$ipAddressDataJson}{rdelim};
    </script>
{/if}
