<div class="card">
    <div class="card-body extra-padding">
        <h3 class="mb-3">DDoS Profile</h3>
        <hr>

        {if $featureUnavailable}
            <div class="alert alert-info">{$errors[0]}</div>
        {elseif $errors}
            {foreach from=$errors item=error}
                <div class="alert alert-danger">{$error}</div>
            {/foreach}
        {/if}

        {if $allowFlowspec && $serverDetail}
            <div id="rsError"></div>

            <div class="row">
                <div class="col-sm-3"><label>Server Name</label></div>
                <div class="col-sm-7 mb-2">{$serverDetail['serverLabel']}</div>
            </div>

            <h4 class="mt-3">Assign IP to Profile</h4>
            {if !$serverProfiles}
                <div class="alert alert-info">No FlowSpec profiles are available on this account.</div>
            {elseif !$assignableBlocks}
                <div class="alert alert-info">This server has no IP addresses.</div>
            {else}
                <form id="frmAssignDDoS" method="post" action="{$modulelink}&action=assignddosip&sid={$sid}">
                    <div class="row">
                        <div class="col-sm-3"><label>Subnet / IP</label></div>
                        <div class="col-sm-5 mb-2">
                            <select class="form-control" name="block" id="ddosBlock">
                                {foreach from=$assignableBlocks item=b}
                                    <option value="{$b['value']}" data-iscidr="{if $b['isCidr']}1{else}0{/if}" data-ipaddressid="{$b['ipAddressId']}" data-datacenter="{$b['dataCenterName']}">{$b['value']}</option>
                                {/foreach}
                            </select>
                            <small class="form-text text-muted">Only subnets/IPs on this server are shown.</small>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-sm-3"><label>Profile</label></div>
                        <div class="col-sm-5 mb-2">
                            <select class="form-control" name="profile" id="ddosProfile"></select>
                            <small class="form-text text-muted" id="ddosProfileNote"></small>
                        </div>
                    </div>
                    <div class="row" id="ddosScopeRow">
                        <div class="col-sm-3"><label>Scope</label></div>
                        <div class="col-sm-9 mb-2">
                            <label class="me-3"><input type="radio" name="scope" value="subnet" checked> Entire subnet</label>
                            <label><input type="radio" name="scope" value="single"> Single IP within this subnet</label>
                        </div>
                    </div>
                    <div class="row" id="ddosSingleIpRow" style="display:none;">
                        <div class="col-sm-3"><label>IP</label></div>
                        <div class="col-sm-5 mb-2">
                            <select class="form-control" name="singleIp" id="ddosSingleIp"></select>
                        </div>
                    </div>
                    <input type="hidden" name="ipInput" id="ddosIpInput" value="">
                    <p>
                        <input id="btnAssignDDoS" type="submit" class="btn btn-primary" value="Assign">
                    </p>
                </form>
            {/if}

            <h4 class="mt-4">Currently Assigned IPs on this Server</h4>
            <table class="table">
                <thead>
                    <tr>
                        <th>Profile</th>
                        <th>IP</th>
                        <th class="text-center">Action</th>
                    </tr>
                </thead>
                <tbody>
                {assign var=rowCount value=0}
                {foreach from=$serverProfiles item=p}
                    {foreach from=$p['assignedIps'] item=entry}
                        {assign var=rowCount value=$rowCount+1}
                        <tr>
                            <td>{$p['name']}</td>
                            <td>{$entry['ip']}</td>
                            <td class="text-center">
                                <form method="post" action="{$modulelink}&action=removeddosip&sid={$sid}" class="frmRemoveDDoS" style="display:inline;">
                                    <input type="hidden" name="dataSourceId" value="{$p['dataSourceId']}">
                                    <input type="hidden" name="profileId" value="{$p['profileId']}">
                                    <input type="hidden" name="ipId" value="{$entry['ipId']}">
                                    <input type="hidden" name="ipAddress" value="{$entry['ip']}">
                                    <button type="submit" class="btn btn-danger btn-sm">Remove</button>
                                </form>
                            </td>
                        </tr>
                    {/foreach}
                {/foreach}
                {if $rowCount == 0}
                    <tr><td colspan="3" class="text-center">No DDoS profile assignments for this server.</td></tr>
                {/if}
                </tbody>
            </table>

            <p>
                <a href="{$modulelink}&sid={$sid}" class="btn btn-default">Back to Manage</a>
            </p>

            <script type="text/javascript">
                var rsModulelink = "{$modulelink}";
                var rsSid = "{$sid}";
                var rsProfiles = {$profilesJson};
            </script>
            {literal}
            <script type="text/javascript">
                jQuery(document).ready(function(){
                    function filterProfiles(){
                        var dc = jQuery('#ddosBlock option:selected').attr('data-datacenter') || '';
                        var known = dc !== '' && dc.toLowerCase() !== 'unknown';
                        var $profile = jQuery('#ddosProfile');
                        var prev = $profile.val();
                        $profile.empty();
                        var shown = 0;
                        jQuery.each(rsProfiles, function(_, p){
                            if(known && p.dc !== dc){ return; }
                            $profile.append(jQuery('<option>').val(p.value).text(p.label));
                            shown++;
                        });
                        if(prev && $profile.find('option[value="' + prev + '"]').length){
                            $profile.val(prev);
                        }
                        if(shown === 0){
                            $profile.append(jQuery('<option>').val('').text('No profiles available for this location'));
                        }
                        jQuery('#ddosProfileNote').text(
                            known ? ('Showing profiles for ' + dc + '.') : 'Location unknown — showing all profiles.'
                        );
                    }

                    function postJson(form){
                        var $form = jQuery(form);
                        var $btn = $form.find('button[type=submit], input[type=submit]');
                        var isInput = $btn.is('input');
                        var oldVal = isInput ? $btn.val() : $btn.text();
                        $btn.attr('disabled', true);
                        if(isInput){ $btn.val('Working...'); } else { $btn.text('Working...'); }
                        jQuery('#rsError').html('');

                        jQuery.ajax({
                            url: $form.attr('action'),
                            method: 'post',
                            data: $form.serialize()
                        }).done(function(result){
                            if(result.success == 1){
                                window.location.reload();
                            }
                            else if(result.errors){
                                var err = '<div class="alert alert-danger"><ul><li>';
                                err += result.errors.join('</li><li>');
                                err += '</li></ul></div>';
                                jQuery('#rsError').html(err);
                                $btn.attr('disabled', false);
                                if(isInput){ $btn.val(oldVal); } else { $btn.text(oldVal); }
                            }
                            else{
                                alert('Something went wrong');
                                $btn.attr('disabled', false);
                                if(isInput){ $btn.val(oldVal); } else { $btn.text(oldVal); }
                            }
                        });
                    }

                    function refreshScopeUI(){
                        var $sel = jQuery('#ddosBlock option:selected');
                        var isCidr = $sel.attr('data-iscidr') === '1';
                        if(isCidr){
                            jQuery('#ddosScopeRow').show();
                        }
                        else{
                            jQuery('#ddosScopeRow').hide();
                            jQuery('input[name=scope][value=subnet]').prop('checked', true);
                        }
                        applyScope();
                    }

                    function applyScope(){
                        var scope = jQuery('input[name=scope]:checked').val() || 'subnet';
                        if(scope === 'single'){
                            jQuery('#ddosSingleIpRow').show();
                            loadSingleIps();
                        }
                        else{
                            jQuery('#ddosSingleIpRow').hide();
                        }
                    }

                    function loadSingleIps(){
                        var $sel = jQuery('#ddosBlock option:selected');
                        var ipAddressId = $sel.attr('data-ipaddressid');
                        var $target = jQuery('#ddosSingleIp');
                        $target.html('<option value="">Loading...</option>').prop('disabled', true);

                        jQuery.ajax({
                            url: rsModulelink + '&action=getblockips&sid=' + rsSid,
                            method: 'post',
                            data: { ipAddressId: ipAddressId }
                        }).done(function(result){
                            $target.empty();
                            if(result.success == 1 && result.ips && result.ips.length){
                                jQuery.each(result.ips, function(_, ip){
                                    $target.append('<option value="' + ip + '">' + ip + '</option>');
                                });
                                $target.prop('disabled', false);
                            }
                            else{
                                $target.append('<option value="">No IPs available</option>');
                            }
                        });
                    }

                    jQuery('#ddosBlock').change(function(){
                        refreshScopeUI();
                        filterProfiles();
                    });
                    jQuery('input[name=scope]').change(applyScope);
                    refreshScopeUI();
                    filterProfiles();

                    jQuery('#frmAssignDDoS').submit(function(e){
                        e.preventDefault();
                        var scope = jQuery('input[name=scope]:checked').val() || 'subnet';
                        var blockVal = jQuery('#ddosBlock').val();
                        var ipInput = (scope === 'single') ? jQuery('#ddosSingleIp').val() : blockVal;
                        if(!ipInput){
                            jQuery('#rsError').html('<div class="alert alert-danger">Please choose an IP.</div>');
                            return;
                        }
                        jQuery('#ddosIpInput').val(ipInput);
                        postJson(this);
                    });

                    jQuery('.frmRemoveDDoS').submit(function(e){
                        e.preventDefault();
                        if(!confirm('Remove this IP from the DDoS profile?')) return;
                        postJson(this);
                    });
                });
            </script>
            {/literal}
        {/if}
    </div>
</div>
