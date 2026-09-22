{if $instantKvmUrl}
    <div class="alert alert-info">
        <strong>Instant KVM</strong>
        <p>Open a dedicated browser console. Console access includes power, keyboard and media controls.</p>
        <a href="{$instantKvmUrl|escape:'html'}" target="_blank" rel="noopener noreferrer" class="btn btn-primary">Open Instant KVM</a>
    </div>
{/if}
<h5 class="rs-section-title">Legacy KVM / IPMI</h5>
{if $error != ''}
    <div class="alert alert-danger">{$error}</div>
{else}
    <div class="alert alert-info">
        Use the KVM Over IP interface to control server power (on, off, reset) and to access the
        server directly from the console when it is not reachable over the network. Advanced users
        can also use KVM to completely re-install the operating system.
    </div>

    <dl class="rs-dl">
        <div><dt>Server Name</dt><dd>{$serverName}</dd></div>
        <div><dt>Your IP</dt><dd>{$yourIP}</dd></div>
        <div><dt>IPMI Access</dt><dd>
            {if $kvmDetails['accessEnabled'] == true}
                <span class="badge badge-success">Enabled</span>
                <button id="btnDisableKVM" type="button" class="btn btn-danger btn-sm ml-2">
                    <i class="fas fa-times"></i> Disable</button>
            {else}
                <span class="badge badge-secondary">Disabled</span>
                <button id="btnEnableKVM" type="button" class="btn btn-success btn-sm ml-2" data-ip="{$yourIP}">
                    <i class="fas fa-check"></i> Enable</button>
            {/if}
        </dd></div>
        <div><dt>KVM IP</dt><dd>
            {$kvmDetails['kvM_IP']}
            {if $kvmDetails['kvM_IP']}
                {if strpos($kvmDetails['kvM_IP'], ':') !== false}
                    {assign var="kvm_ip" value="["|cat:$kvmDetails['kvM_IP']|cat:"]"}
                {else}
                    {assign var="kvm_ip" value=$kvmDetails['kvM_IP']}
                {/if}
                <a href="https://{$kvm_ip}" target="_blank" rel="noopener" class="btn btn-primary btn-sm ml-2">
                    <i class="fas fa-external-link-alt"></i> Launch KVM</a>
            {/if}
        </dd></div>
        <div><dt>KVM Username</dt><dd>{$kvmDetails['kvM_User']}</dd></div>
        <div><dt>KVM Password</dt><dd>{$kvmDetails['kvM_Password']}</dd></div>
    </dl>

    <h5 class="rs-section-title">IPMI Sessions</h5>
    <table class="table table-list">
        <thead>
            <tr><th>#</th><th>Server Name</th><th>Proxy IP</th><th>Expires</th></tr>
        </thead>
        <tbody>
            {foreach from=$IPMISessions key=key item=item}
                <tr>
                    <td>{$key + 1}</td>
                    <td>{$item.serverName}</td>
                    <td>{$item.proxyIP}</td>
                    <td>{$item.expirationDateTime|date_format:"%m/%d/%Y %I:%M:%S %p"}</td>
                </tr>
            {foreachelse}
                <tr><td colspan="4" class="rs-empty">No active IPMI sessions.</td></tr>
            {/foreach}
        </tbody>
    </table>
{/if}
