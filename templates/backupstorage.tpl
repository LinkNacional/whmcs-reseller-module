{if $error != ''}
    <div class="alert alert-danger">{$error|escape:'html'}</div>
{else}
    <form id="frmbackupStorage" method="post" action="">
        <dl class="rs-dl">
            <div><dt>Server Name</dt><dd>{$backupStorage['serverLabel']|escape:'html'}</dd></div>
            <div><dt>Backup Space Name</dt><dd>{$backupStorage['backupSpaceName']|escape:'html'}</dd></div>
            <div><dt>Total Size</dt><dd>{$backupStorage['totalSize']|escape:'html'}</dd></div>
            <div><dt>Size Remaining</dt><dd>{$backupStorage['sizeRemaining']|escape:'html'}</dd></div>
        </dl>

        {foreach from=$backupStorage.ftp item=ftp}
            <h5 class="rs-section-title">
                {if $ftp.linkType == 'Private'}
                    <i class="fas fa-lock"></i> Private Account
                {elseif $ftp.linkType == 'Public'}
                    <i class="fas fa-globe"></i> Public Account
                {/if}
            </h5>
            <dl class="rs-dl">
                <div><dt>Name</dt><dd>{$ftp.userName|escape:'html'}</dd></div>
                <div><dt>FTP IP Address</dt><dd>
                    {if $ftp.linkType == 'Private'}{$backupStorage.ftpPrivateIP|escape:'html'}
                    {elseif $ftp.linkType == 'Public'}{$backupStorage.ftpPublicIP|escape:'html'}{/if}
                </dd></div>
                <div><dt>Password</dt><dd>
                    <input type="text" class="form-control" name="ftpPassword[]" value="" style="max-width:320px;">
                </dd></div>
                <div><dt>Enable</dt><dd>
                    <select class="form-control" name="enable[]" style="max-width:160px;">
                        <option value="true" {if $ftp.enabledSw == 'true'}selected{/if}>Yes</option>
                        <option value="false" {if $ftp.enabledSw == 'false'}selected{/if}>No</option>
                    </select>
                </dd></div>
            </dl>
            <input type="hidden" name="ftpAccountId[]" value="{$ftp.ftpAccountsId}">
        {/foreach}

        <div class="rs-actions mt-3">
            <button id="btnUpdateStorage" type="submit" class="btn btn-primary">
                <i class="fas fa-save"></i> Update</button>
        </div>
    </form>
{/if}
