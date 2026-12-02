{if $featureUnavailable}
    <div class="alert alert-info">{$errors[0]|escape:'html'}</div>
{elseif $errors}
    {foreach from=$errors item=error}
        <div class="alert alert-danger">{$error|escape:'html'}</div>
    {/foreach}
{/if}

{if $allowFlowspec && $serverDetail}
    <dl class="rs-dl">
        <div><dt>Server Name</dt><dd>{$serverDetail['serverLabel']|escape:'html'}</dd></div>
    </dl>

    <h5 class="rs-section-title">Assign IP to Profile</h5>
    {if !$serverProfiles}
        <div class="alert alert-info">No FlowSpec profiles are available on this account.</div>
    {elseif !$assignableBlocks}
        <div class="alert alert-info">This server has no IP addresses.</div>
    {else}
        <form id="frmAssignDDoS" method="post" action="">
            <dl class="rs-dl">
                <div><dt>Subnet / IP</dt><dd>
                    <select class="form-control" name="block" id="ddosBlock" style="max-width:320px;">
                        {foreach from=$assignableBlocks item=b}
                            <option value="{$b['value']|escape:'html'}" data-iscidr="{if $b['isCidr']}1{else}0{/if}" data-ipaddressid="{$b['ipAddressId']}" data-datacenter="{$b['dataCenterName']|escape:'html'}">{$b['value']|escape:'html'}</option>
                        {/foreach}
                    </select>
                    <small class="form-text text-muted">Only subnets/IPs on this server are shown.</small>
                </dd></div>
                <div><dt>Profile</dt><dd>
                    <select class="form-control" name="profile" id="ddosProfile" style="max-width:320px;"></select>
                    <small class="form-text text-muted" id="ddosProfileNote"></small>
                </dd></div>
                <div id="ddosScopeRow"><dt>Scope</dt><dd>
                    <label class="mr-3"><input type="radio" name="scope" value="subnet" checked> Entire subnet</label>
                    <label><input type="radio" name="scope" value="single"> Single IP within this subnet</label>
                </dd></div>
                <div id="ddosSingleIpRow" style="display:none;"><dt>IP</dt><dd>
                    <select class="form-control" name="singleIp" id="ddosSingleIp" style="max-width:320px;"></select>
                </dd></div>
            </dl>
            <input type="hidden" name="ipInput" id="ddosIpInput" value="">
            <div class="rs-actions mt-3">
                <button id="btnAssignDDoS" type="submit" class="btn btn-primary">
                    <i class="fas fa-shield-alt"></i> Assign</button>
            </div>
        </form>
    {/if}

    <h5 class="rs-section-title">Currently Assigned IPs on this Server</h5>
    <table class="table table-list">
        <thead>
            <tr><th>Profile</th><th>IP</th><th class="text-center">Action</th></tr>
        </thead>
        <tbody>
        {assign var=rowCount value=0}
        {foreach from=$serverProfiles item=p}
            {foreach from=$p['assignedIps'] item=entry}
                {assign var=rowCount value=$rowCount+1}
                <tr>
                    <td>{$p['name']|escape:'html'}</td>
                    <td>{$entry['ip']|escape:'html'}</td>
                    <td class="text-center">
                        <form method="post" action="" class="frmRemoveDDoS" style="display:inline;">
                            <input type="hidden" name="dataSourceId" value="{$p['dataSourceId']}">
                            <input type="hidden" name="profileId" value="{$p['profileId']}">
                            <input type="hidden" name="ipId" value="{$entry['ipId']}">
                            <input type="hidden" name="ipAddress" value="{$entry['ip']|escape:'html'}">
                            <button type="submit" class="btn btn-danger btn-sm">
                                <i class="fas fa-trash"></i> Remove</button>
                        </form>
                    </td>
                </tr>
            {/foreach}
        {/foreach}
        {if $rowCount == 0}
            <tr><td colspan="3" class="rs-empty">No DDoS profile assignments for this server.</td></tr>
        {/if}
        </tbody>
    </table>

    <script type="text/javascript">
        window.RSPanel = window.RSPanel || {};
        window.RSPanel.tabData = {ldelim}profiles: {$profilesJson}{rdelim};
    </script>
{/if}
