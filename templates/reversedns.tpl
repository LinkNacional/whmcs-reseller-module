{if $error != ''}
    <div class="alert alert-danger">{$error|escape:'html'}</div>
{/if}
{if $ipAddressList}
    <form id="frmrDNS" method="post" action="">
        <dl class="rs-dl">
            <div><dt>Server Name</dt><dd>{$serverDetail['serverLabel']|escape:'html'}</dd></div>
            <div><dt>IP Block</dt><dd>
                <select class="form-control" name="ipBlock" id="ipBlock" style="max-width:320px;">
                    {foreach from=$ipAddressList item=ipData}
                        <option value="{$ipData['ipAddressId']}"{if $ipData['ipAddressId'] == $ipAddressId} selected{/if}>{$ipData['ipDescription']|escape:'html'}</option>
                    {/foreach}
                </select>
            </dd></div>
            <div><dt>IP Address</dt><dd>
                <select class="form-control" name="ipAddress" id="ipAddress" style="max-width:320px;"{if !$rDNSIPs} disabled{/if}>
                    {if !$rDNSIPs}<option value="">No IPs available</option>{/if}
                    {foreach from=$rDNSIPs item=item}
                        <option value="{$item}">{$item}</option>
                    {/foreach}
                </select>
            </dd></div>
            <div><dt>Reverse DNS Record</dt><dd>
                <input type="text" class="form-control" name="rDNSRecord" value="" style="max-width:320px;">
            </dd></div>
        </dl>
        <input type="hidden" name="ipAddressId" value="{$ipAddressId}">
        <div class="rs-actions mt-3">
            <button id="btnSaveReverseDNS" type="submit" class="btn btn-primary"{if !$rDNSIPs} disabled{/if}>
                <i class="fas fa-save"></i> Update</button>
        </div>
    </form>
{/if}
