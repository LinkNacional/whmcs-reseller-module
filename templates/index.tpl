{if $error != ''}
<div class="card">
    <div class="card-body extra-padding">
        <h3 class="mb-3">Manage Server</h3>
        <hr>
        <div class="alert alert-danger">{$error}</div>
    </div>
</div>
{else}
<div class="card rs-panel">
    <div class="card-body extra-padding">

        <div class="rs-header">
            <h3><i class="fas fa-server"></i> Manage Server</h3>
            {if $serverName}<span class="rs-server-name">{$serverName}</span>{/if}
            <div class="rs-header-actions">
                <button type="button" id="btnPowerOn" class="btn btn-success btn-sm">
                    <i class="fas fa-power-off"></i> Power On</button>
                <button type="button" id="btnPowerOff" class="btn btn-danger btn-sm">
                    <i class="fas fa-power-off"></i> Power Off</button>
            </div>
        </div>

        <ul class="nav nav-tabs" id="rsTabNav" role="tablist">
            <li class="nav-item"><a class="nav-link active" data-rs-tab="overview"><i class="fas fa-info-circle"></i> Overview</a></li>
            <li class="nav-item"><a class="nav-link" data-rs-tab="os"><i class="fas fa-compact-disc"></i> Operating System</a></li>
            <li class="nav-item"><a class="nav-link" data-rs-tab="kvm"><i class="fas fa-desktop"></i> KVM</a></li>
            <li class="nav-item"><a class="nav-link" data-rs-tab="bandwidth"><i class="fas fa-chart-area"></i> Bandwidth</a></li>
            <li class="nav-item"><a class="nav-link" data-rs-tab="backup"><i class="fas fa-database"></i> Backup Storage</a></li>
            <li class="nav-item"><a class="nav-link" data-rs-tab="rdns"><i class="fas fa-globe"></i> Reverse DNS</a></li>
            <li class="nav-item"><a class="nav-link" data-rs-tab="ddos"><i class="fas fa-shield-alt"></i> DDoS Profile</a></li>
        </ul>

        <div id="rsTabContent" class="rs-tab-content"></div>

    </div>
</div>

{* Reusable confirm modal — driven by RSPanel.confirm() *}
<div class="rs-modal" id="rsConfirmModal" role="dialog" aria-modal="true">
    <div class="rs-modal-dialog">
        <div class="rs-modal-header">
            <span>Please confirm</span>
            <button type="button" class="rs-modal-close" aria-label="Close">&times;</button>
        </div>
        <div class="rs-modal-body">
            <p class="rs-confirm-message mb-0"></p>
        </div>
        <div class="rs-modal-footer">
            <button type="button" class="btn btn-default rs-confirm-cancel">Cancel</button>
            <button type="button" class="btn btn-primary rs-confirm-ok">Confirm</button>
        </div>
    </div>
</div>

{* MAC-address editor modal — opened from per-IP Edit buttons on the overview *}
<div class="rs-modal" id="rsMacModal" role="dialog" aria-modal="true">
    <div class="rs-modal-dialog">
        <div class="rs-modal-header">
            <span>Edit MAC Address</span>
            <button type="button" class="rs-modal-close" aria-label="Close">&times;</button>
        </div>
        <div class="rs-modal-body">
            <p class="mb-2"><strong>IP:</strong> <span class="rs-mac-ip"></span></p>
            <div class="mb-2">
                <label class="mr-3"><input type="radio" name="rsMacType" value="server"> Use Server MAC</label>
                <label><input type="radio" name="rsMacType" value="custom"> Use Custom MAC</label>
            </div>
            <input type="text" class="form-control rs-mac-custom" placeholder="aa:bb:cc:dd:ee:ff">
        </div>
        <div class="rs-modal-footer">
            <button type="button" class="btn btn-default rs-mac-cancel">Cancel</button>
            <button type="button" class="btn btn-primary rs-mac-save"><i class="fas fa-save"></i> Save</button>
        </div>
    </div>
</div>

<script type="text/javascript">
    window.RSPanel = window.RSPanel || {};
    window.RSPanel.modulelink = "{$modulelink}";
    window.RSPanel.sid = "{$sid}";
    window.RSPanel.csrf = "{$csrfToken|escape:'javascript'}";
</script>
{/if}
