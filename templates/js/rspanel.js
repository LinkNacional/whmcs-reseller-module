/* ReliableSite reseller module — client area UI controller.
   Shared tab loader, AJAX helper, toast + confirm-modal system, and
   per-tab wiring. Replaces the inline jQuery that used to be duplicated
   across every template. */
(function ($) {
    'use strict';

    var RS = window.RSPanel = window.RSPanel || {};
    RS.tabData = RS.tabData || {};

    /* ---- CSRF: attach the session token to every POST ------------------ */
    $.ajaxPrefilter(function (o) {
        var token = RS.csrf || '';
        if (!token || (o.type || '').toUpperCase() !== 'POST') { return; }
        if (o.data instanceof FormData) { o.data.append('csrf_token', token); }
        else if (typeof o.data === 'string') { o.data += (o.data ? '&' : '') + 'csrf_token=' + encodeURIComponent(token); }
        else { o.data = o.data || {}; o.data.csrf_token = token; }
    });

    /* ---- Root password reveal (fetched on demand, never in page HTML) -- */
    $(document).on('click', '#rsShowKvmPassword', function () {
        var $b = $(this), $s = $('#rsKvmPasswordValue');
        if ($b.data('loading')) { return; }
        if ($s.data('loaded') === 1) { $s.text('\u2022\u2022\u2022\u2022\u2022\u2022\u2022\u2022'); $s.data('loaded', 0); $b.text('Show'); return; }
        $b.data('loading', 1).prop('disabled', true);
        RS.post('getkvmpassword', {}).done(function (r) {
            if (r && r.success && typeof r.password === 'string') {
                $s.text(r.password); $s.data('loaded', 1); $b.text('Hide');
            } else {
                RS.toast('danger', (r && r.errors && r.errors[0]) || 'Could not load the KVM password.');
            }
        }).fail(function () {
            RS.toast('danger', 'Could not load the KVM password.');
        }).always(function () {
            $b.data('loading', 0).prop('disabled', false);
        });
    });

    $(document).on('click', '#rsShowPassword', function () {
        var $b = $(this), $s = $('#rsPasswordValue');
        if ($b.data('loading')) { return; }
        if ($s.data('loaded') === 1) { $s.text('\u2022\u2022\u2022\u2022\u2022\u2022\u2022\u2022'); $s.data('loaded', 0); $b.text('Show'); return; }
        $b.data('loading', 1).prop('disabled', true);
        RS.post('getserverpassword', {}).done(function (r) {
            if (r && r.success && typeof r.password === 'string') {
                $s.text(r.password); $s.data('loaded', 1); $b.text('Hide');
            } else {
                RS.toast('danger', (r && r.errors && r.errors[0]) || 'Could not load the password.');
            }
        }).fail(function () {
            RS.toast('danger', 'Could not load the password.');
        }).always(function () {
            $b.data('loading', 0).prop('disabled', false);
        });
    });

    /* ---- URL helpers -------------------------------------------------- */
    function actionUrl(action) {
        return RS.modulelink + '&sid=' + encodeURIComponent(RS.sid) + '&action=' + encodeURIComponent(action);
    }
    function tabUrl(tab, params) {
        var url = RS.modulelink + '&sid=' + encodeURIComponent(RS.sid) +
            '&action=tab&tab=' + encodeURIComponent(tab) + '&ajax=1';
        if (params) {
            $.each(params, function (k, v) {
                url += '&' + encodeURIComponent(k) + '=' + encodeURIComponent(v);
            });
        }
        return url;
    }

    /* ---- AJAX --------------------------------------------------------- */
    RS.post = function (action, data) {
        data = data || {};
        if (RS.csrf) { data.csrf_token = RS.csrf; }
        return $.ajax({ url: actionUrl(action), method: 'post', dataType: 'json', data: data });
    };

    /* ---- Button busy state ------------------------------------------- */
    function busy($btn, on, label) {
        if (on) {
            if ($btn.data('rs-old') == null) { $btn.data('rs-old', $btn.html()); }
            $btn.prop('disabled', true);
            if (label) { $btn.html('<i class="fas fa-spinner fa-spin"></i> ' + label); }
        } else {
            $btn.prop('disabled', false);
            if ($btn.data('rs-old') != null) { $btn.html($btn.data('rs-old')); $btn.removeData('rs-old'); }
        }
    }
    RS.busy = busy;

    /* ---- Toasts ------------------------------------------------------- */
    RS.toast = function (type, message) {
        var icons = {
            success: 'fa-check-circle', danger: 'fa-exclamation-circle',
            warning: 'fa-exclamation-triangle', info: 'fa-info-circle'
        };
        var $c = $('#rsToastContainer');
        if (!$c.length) { $c = $('<div id="rsToastContainer" class="rs-toast-container"></div>').appendTo('body'); }

        var $t = $('<div class="rs-toast rs-toast-' + type + '">' +
            '<i class="fas ' + (icons[type] || icons.info) + '"></i>' +
            '<span></span><button type="button" class="rs-toast-close" aria-label="Close">&times;</button></div>');
        $t.find('span').text(message);
        $c.append($t);
        window.requestAnimationFrame(function () { $t.addClass('rs-toast-show'); });

        var timer = setTimeout(close, 5500);
        function close() {
            clearTimeout(timer);
            $t.removeClass('rs-toast-show');
            setTimeout(function () { $t.remove(); }, 300);
        }
        $t.find('.rs-toast-close').on('click', close);
    };

    /* Show errors[] from a JSON response, or a generic message. */
    RS.fail = function (result) {
        var msg = (result && result.errors && result.errors.length) ?
            result.errors.join('\n') : 'Something went wrong. Please try again.';
        RS.toast('danger', msg);
    };

    /* ---- Confirm modal (Promise-based) -------------------------------- */
    RS.confirm = function (message, opts) {
        opts = opts || {};
        return new Promise(function (resolve) {
            var $m = $('#rsConfirmModal');
            $m.find('.rs-confirm-message').text(message);
            $m.find('.rs-modal-header span').text(opts.title || 'Please confirm');

            var $ok = $m.find('.rs-confirm-ok');
            $ok.text(opts.okText || 'Confirm')
                .removeClass('btn-primary btn-danger')
                .addClass(opts.danger ? 'btn-danger' : 'btn-primary');

            function cleanup(result) {
                $m.removeClass('rs-modal-show');
                $ok.off('click.rs');
                $m.off('click.rs');
                $(document).off('keydown.rsmodal');
                resolve(result);
            }
            $ok.on('click.rs', function () { cleanup(true); });
            $m.find('.rs-confirm-cancel, .rs-modal-close').off('click.rs').on('click.rs', function () { cleanup(false); });
            $m.on('click.rs', function (e) { if (e.target === $m[0]) { cleanup(false); } });
            $(document).on('keydown.rsmodal', function (e) { if (e.key === 'Escape') { cleanup(false); } });

            $m.addClass('rs-modal-show');
        });
    };

    /* ---- Tab loading -------------------------------------------------- */
    var SKELETON = '<div class="rs-skeleton"><div class="rs-skel-line rs-skel-title"></div>' +
        new Array(7).join('<div class="rs-skel-row">' +
            '<div class="rs-skel-line rs-skel-label"></div>' +
            '<div class="rs-skel-line rs-skel-value"></div></div>') + '</div>';

    RS.loadTab = function (tab, params) {
        tab = tab || 'overview';
        var $content = $('#rsTabContent');
        if (!$content.length) { return; }

        $('#rsTabNav .nav-link').removeClass('active')
            .filter('[data-rs-tab="' + tab + '"]').addClass('active');
        $content.html(SKELETON);
        RS.currentTab = tab;
        RS.tabData = {};

        try {
            var u = new URL(window.location.href);
            u.searchParams.set('tab', tab);
            window.history.replaceState(null, '', u.toString());
        } catch (e) { /* deep-link is best-effort */ }

        $.ajax({ url: tabUrl(tab, params), method: 'get', dataType: 'html' })
            .done(function (html) {
                // #rsTabContent is a persistent element — only its innerHTML is
                // swapped between tabs. Each RS.tabInit[tab]() binds its handlers
                // as *delegated* events on this container, so re-initialising a
                // tab (revisiting it, or changing the rDNS IP block, which reloads
                // the tab) would stack another copy of every handler. A single
                // form submit would then fire N duplicate AJAX POSTs at once,
                // hammering the API and tripping its rate limit (error 1015).
                // Strip any previously-bound delegated handlers before wiring the
                // fresh content so exactly one set is ever active.
                $content.off();
                $content.html(html);
                if (RS.tabInit[tab]) { RS.tabInit[tab]($content); }
            })
            .fail(function () {
                $content.html('<div class="alert alert-danger">' +
                    'Failed to load this section. Please try again.</div>');
            });
    };

    RS.tabInit = {};

    /* ================================================================== */
    /* Overview tab                                                       */
    /* Power buttons live in the shell header and are bound at bootstrap. */
    /* Per-IP "Edit MAC" buttons open the shared MAC modal.               */
    /* ================================================================== */
    function openMacModal(ip, currentCustomMac, hasServerMac) {
        var $m = $('#rsMacModal');
        var $type = $m.find('input[name=rsMacType]');
        var $serverLabel = $type.filter('[value=server]').closest('label');
        var $custom = $m.find('.rs-mac-custom');

        $m.find('.rs-mac-ip').text(ip);
        // Hide the "Use Server MAC" choice if the server doesn't expose one.
        $serverLabel.toggle(!!hasServerMac);
        var isCustom = !hasServerMac || !!currentCustomMac;
        $type.filter('[value=' + (isCustom ? 'custom' : 'server') + ']').prop('checked', true);
        $custom.val(currentCustomMac || '').prop('disabled', !isCustom);

        function close() {
            $m.removeClass('rs-modal-show');
            $m.find('.rs-mac-save, .rs-mac-cancel, .rs-modal-close').off('click.rs');
            $type.off('change.rs');
            $m.off('click.rs');
            $(document).off('keydown.rsmacmodal');
        }

        $type.on('change.rs', function () {
            $custom.prop('disabled', $(this).val() !== 'custom');
            if ($(this).val() === 'custom') { $custom.trigger('focus'); }
        });

        $m.find('.rs-mac-save').on('click.rs', function () {
            var $btn = $(this);
            var macAddrType = $type.filter(':checked').val();
            var customMAC = $custom.val();
            if (macAddrType === 'custom' && !customMAC) {
                RS.toast('warning', 'Please enter a custom MAC address.');
                return;
            }
            busy($btn, true, 'Saving...');
            RS.post('setmacaddress', { ip: ip, macAddrType: macAddrType, customMAC: customMAC })
                .done(function (r) {
                    if (r.success == 1) {
                        RS.toast('success', 'MAC address updated.');
                        close();
                        RS.loadTab('overview');
                    } else {
                        RS.fail(r);
                        busy($btn, false);
                    }
                })
                .fail(function () { RS.fail(); busy($btn, false); });
        });

        $m.find('.rs-mac-cancel, .rs-modal-close').on('click.rs', close);
        $m.on('click.rs', function (e) { if (e.target === $m[0]) { close(); } });
        $(document).on('keydown.rsmacmodal', function (e) { if (e.key === 'Escape') { close(); } });

        $m.addClass('rs-modal-show');
    }

    RS.tabInit.overview = function ($c) {
        $c.on('click', '.rs-edit-mac', function () {
            var $btn = $(this);
            openMacModal(
                $btn.data('ip'),
                $btn.data('custommac') || '',
                String($btn.data('hasservermac')) === '1'
            );
        });
    };

    /* ================================================================== */
    /* Operating System tab                                               */
    /* ================================================================== */
    RS.tabInit.os = function ($c) {
        /* Installation in progress view */
        $c.on('click', '#btnRefreshOS', function (e) {
            e.preventDefault();
            RS.loadTab('os');
        });
        $c.on('click', '#btnCancelInstall', function () {
            var $btn = $(this);
            RS.confirm('Cancel the running OS installation?',
                { okText: 'Cancel Install', danger: true }).then(function (ok) {
                if (!ok) { return; }
                busy($btn, true, 'Cancelling...');
                RS.post('cancelinstallos').done(function (r) {
                    if (r.success == 1) { RS.toast('success', 'Installation cancelled.'); RS.loadTab('os'); }
                    else { RS.fail(r); busy($btn, false); }
                }).fail(function () { RS.fail(); busy($btn, false); });
            });
        });

        /* Install form view */
        var ipData = RS.tabData.ipAddressData || {};
        function syncBlock() {
            var block = $c.find('#serverIPBlock').val();
            $c.find('#serverIP option').hide();
            $c.find('#serverIP option[data-ipblock="' + block + '"]').show();
            $c.find('#serverIP').val($c.find('#serverIP option[data-ipblock="' + block + '"]:first').val());
            if (ipData[block]) {
                $c.find('#serverGateway').val(ipData[block].gateway);
                $c.find('#serverNetmask').val(ipData[block].subnet);
            }
        }
        $c.on('change', '#serverIPBlock', syncBlock);
        if ($c.find('#serverIPBlock').length) { syncBlock(); }

        $c.on('change', '#operatingSystemId', function () {
            var osId = $(this).val();
            var $dd = $c.find('#partitioningSchemeId');
            $dd.html('<option value="">--Please Select--</option>').prop('disabled', true);
            if (!osId) { return; }
            $dd.html('<option value="">Fetching...</option>');
            RS.post('getpartitioningschemes', { operatingSystemId: osId }).done(function (r) {
                if (r.success == 1) {
                    var opts = '<option value="">--Please Select--</option>';
                    $.each(r.partitionSchemes || [], function (_, p) {
                        opts += '<option value="' + p.partitioningSchemeId + '">' + p.title + '</option>';
                    });
                    $dd.html(opts).prop('disabled', false);
                } else { RS.fail(r); $dd.html('<option value="">--Please Select--</option>'); }
            }).fail(function () { RS.fail(); $dd.html('<option value="">--Please Select--</option>'); });
        });

        $c.on('submit', '#frmInstallOS', function (e) {
            e.preventDefault();
            var $form = $(this);
            var $btn = $form.find('#btnInstallOS');
            RS.confirm('This will WIPE ALL DATA on the server and reinstall the OS. Continue?',
                { okText: 'Install OS', danger: true }).then(function (ok) {
                if (!ok) { return; }
                busy($btn, true, 'Installing...');
                RS.post('installos', $form.serialize()).done(function (r) {
                    if (r.success == 1) { RS.toast('success', 'OS installation started.'); RS.loadTab('os'); }
                    else { RS.fail(r); busy($btn, false); }
                }).fail(function () { RS.fail(); busy($btn, false); });
            });
        });
    };

    /* ================================================================== */
    /* KVM tab                                                            */
    /* ================================================================== */
    RS.tabInit.kvm = function ($c) {
        $c.on('click', '#btnEnableKVM', function () {
            var $btn = $(this);
            busy($btn, true, 'Enabling...');
            RS.post('enablekvm', { remoteIP: $btn.data('ip') || '' }).done(function (r) {
                if (r.success == 1) { RS.toast('success', 'KVM access enabled.'); RS.loadTab('kvm'); }
                else { RS.fail(r); busy($btn, false); }
            }).fail(function () { RS.fail(); busy($btn, false); });
        });
        $c.on('click', '#btnDisableKVM', function () {
            var $btn = $(this);
            RS.confirm('Disable KVM access for this server?',
                { okText: 'Disable', danger: true }).then(function (ok) {
                if (!ok) { return; }
                busy($btn, true, 'Disabling...');
                RS.post('disablekvm').done(function (r) {
                    if (r.success == 1) { RS.toast('success', 'KVM access disabled.'); RS.loadTab('kvm'); }
                    else { RS.fail(r); busy($btn, false); }
                }).fail(function () { RS.fail(); busy($btn, false); });
            });
        });
    };

    /* ================================================================== */
    /* Bandwidth tab                                                      */
    /* ================================================================== */
    RS.tabInit.bandwidth = function ($c) {
        $c.on('change', '#statPeriod, #statTimeZone', function () {
            RS.loadTab('bandwidth', {
                period: $c.find('#statPeriod').val(),
                tz: $c.find('#statTimeZone').val()
            });
        });

        var data = RS.tabData.chartData;
        if (!data || !$c.find('#bwstateChart').length) { return; }

        function draw() {
            var chart = new window.google.visualization.AreaChart(
                document.getElementById('bwstateChart'));
            chart.draw(window.google.visualization.arrayToDataTable(data), {
                title: RS.tabData.chartTitle || '',
                legend: { position: 'top', maxLines: 3 },
                hAxis: { title: 'Period' },
                vAxis: { title: 'Volume (MB)', minValue: 0 },
                chartArea: { width: '85%' }
            });
        }
        function render() {
            window.google.charts.load('current', { packages: ['corechart'] });
            window.google.charts.setOnLoadCallback(draw);
        }
        if (window.google && window.google.charts) {
            render();
        } else {
            $.getScript('https://www.gstatic.com/charts/loader.js').done(render)
                .fail(function () {
                    $c.find('#bwstateChart').html('<div class="rs-empty">Unable to load the chart library.</div>');
                });
        }
    };

    /* ================================================================== */
    /* Backup Storage tab                                                 */
    /* ================================================================== */
    RS.tabInit.backup = function ($c) {
        $c.on('submit', '#frmbackupStorage', function (e) {
            e.preventDefault();
            var $form = $(this);
            var $btn = $form.find('#btnUpdateStorage');
            busy($btn, true, 'Updating...');
            RS.post('updatebackupstorage', $form.serialize()).done(function (r) {
                if (r.success == 1) { RS.toast('success', 'Backup storage updated.'); RS.loadTab('backup'); }
                else { RS.fail(r); busy($btn, false); }
            }).fail(function () { RS.fail(); busy($btn, false); });
        });
    };

    /* ================================================================== */
    /* Reverse DNS tab                                                    */
    /* ================================================================== */
    RS.tabInit.rdns = function ($c) {
        $c.on('change', '#ipBlock', function () {
            RS.loadTab('rdns', { ipid: $(this).val() });
        });

        $c.on('change', '#ipAddress', function () {
            var ip = $(this).val();
            var $rec = $c.find('input[name=rDNSRecord]');
            $rec.val('');
            if (!ip) { return; }
            var $sel = $(this).prop('disabled', true);
            RS.post('getreversedns', {
                ipAddressId: $c.find('#ipBlock').val(),
                ipAddress: ip
            }).done(function (r) {
                if (r.success == 1) { $rec.val(r.dnsRecord); }
                else { RS.fail(r); }
            }).fail(function () { RS.fail(); })
              .always(function () { $sel.prop('disabled', false); });
        });

        $c.on('submit', '#frmrDNS', function (e) {
            e.preventDefault();
            var $form = $(this);
            var $btn = $form.find('#btnSaveReverseDNS');
            busy($btn, true, 'Updating...');
            RS.post('setreversedns', $form.serialize()).done(function (r) {
                if (r.success == 1) { RS.toast('success', 'Reverse DNS record updated.'); }
                else { RS.fail(r); }
            }).fail(function () { RS.fail(); }).always(function () { busy($btn, false); });
        });

        $c.find('#ipAddress').trigger('change');
    };

    /* ================================================================== */
    /* DDoS Profile tab                                                   */
    /* ================================================================== */
    RS.tabInit.ddos = function ($c) {
        var profiles = RS.tabData.profiles || [];

        function filterProfiles() {
            var dc = $c.find('#ddosBlock option:selected').attr('data-datacenter') || '';
            var known = dc !== '' && dc.toLowerCase() !== 'unknown';
            var $p = $c.find('#ddosProfile');
            var prev = $p.val();
            $p.empty();
            var shown = 0;
            $.each(profiles, function (_, p) {
                if (known && p.dc !== dc) { return; }
                $p.append($('<option>').val(p.value).text(p.label));
                shown++;
            });
            if (prev && $p.find('option[value="' + prev + '"]').length) { $p.val(prev); }
            if (shown === 0) { $p.append($('<option>').val('').text('No profiles available for this location')); }
            $c.find('#ddosProfileNote').text(known ?
                'Showing profiles for ' + dc + '.' : 'Location unknown — showing all profiles.');
        }

        function refreshScope() {
            var isCidr = $c.find('#ddosBlock option:selected').attr('data-iscidr') === '1';
            $c.find('#ddosScopeRow').toggle(isCidr);
            if (!isCidr) { $c.find('input[name=scope][value=subnet]').prop('checked', true); }
            applyScope();
        }
        function applyScope() {
            var single = ($c.find('input[name=scope]:checked').val() || 'subnet') === 'single';
            $c.find('#ddosSingleIpRow').toggle(single);
            if (single) { loadSingleIps(); }
        }
        function loadSingleIps() {
            var ipAddressId = $c.find('#ddosBlock option:selected').attr('data-ipaddressid');
            var $t = $c.find('#ddosSingleIp');
            $t.html('<option value="">Loading...</option>').prop('disabled', true);
            RS.post('getblockips', { ipAddressId: ipAddressId }).done(function (r) {
                $t.empty();
                if (r.success == 1 && r.ips && r.ips.length) {
                    $.each(r.ips, function (_, ip) { $t.append($('<option>').val(ip).text(ip)); });
                    $t.prop('disabled', false);
                } else {
                    $t.append('<option value="">No IPs available</option>');
                }
            }).fail(function () { $t.html('<option value="">No IPs available</option>'); });
        }

        $c.on('change', '#ddosBlock', function () { refreshScope(); filterProfiles(); });
        $c.on('change', 'input[name=scope]', applyScope);

        $c.on('submit', '#frmAssignDDoS', function (e) {
            e.preventDefault();
            var $form = $(this);
            var scope = $c.find('input[name=scope]:checked').val() || 'subnet';
            var ipInput = scope === 'single' ? $c.find('#ddosSingleIp').val() : $c.find('#ddosBlock').val();
            if (!ipInput) { RS.toast('warning', 'Please choose an IP.'); return; }
            $c.find('#ddosIpInput').val(ipInput);
            var $btn = $form.find('#btnAssignDDoS');
            busy($btn, true, 'Assigning...');
            RS.post('assignddosip', $form.serialize()).done(function (r) {
                if (r.success == 1) { RS.toast('success', 'IP assigned to DDoS profile.'); RS.loadTab('ddos'); }
                else { RS.fail(r); busy($btn, false); }
            }).fail(function () { RS.fail(); busy($btn, false); });
        });

        $c.on('submit', '.frmRemoveDDoS', function (e) {
            e.preventDefault();
            var $form = $(this);
            RS.confirm('Remove this IP from the DDoS profile?',
                { okText: 'Remove', danger: true }).then(function (ok) {
                if (!ok) { return; }
                var $btn = $form.find('button[type=submit]');
                busy($btn, true, 'Removing...');
                RS.post('removeddosip', $form.serialize()).done(function (r) {
                    if (r.success == 1) { RS.toast('success', 'IP removed from DDoS profile.'); RS.loadTab('ddos'); }
                    else { RS.fail(r); busy($btn, false); }
                }).fail(function () { RS.fail(); busy($btn, false); });
            });
        });

        if ($c.find('#ddosBlock').length) { refreshScope(); filterProfiles(); }
    };

    /* ---- Bootstrap ---------------------------------------------------- */
    $(function () {
        if (!$('.rs-panel').length) { return; }

        $('#rsTabNav').on('click', '.nav-link', function (e) {
            e.preventDefault();
            RS.loadTab($(this).data('rs-tab'));
        });

        // Power controls live in the persistent shell header.
        $('.rs-panel').on('click', '#btnPowerOn', function () {
            var $btn = $(this);
            RS.confirm('Power ON this server? This may cause data loss or corruption.',
                { okText: 'Power On' }).then(function (ok) {
                if (!ok) { return; }
                busy($btn, true, 'Working...');
                RS.post('dopoweron').done(function (r) {
                    if (r.success == 1) { RS.toast('success', 'Server powered on.'); }
                    else { RS.fail(r); }
                }).fail(function () { RS.fail(); }).always(function () { busy($btn, false); });
            });
        });
        $('.rs-panel').on('click', '#btnPowerOff', function () {
            var $btn = $(this);
            RS.confirm('Power OFF this server? This may cause data loss or corruption.',
                { okText: 'Power Off', danger: true }).then(function (ok) {
                if (!ok) { return; }
                busy($btn, true, 'Working...');
                RS.post('dopoweroff').done(function (r) {
                    if (r.success == 1) { RS.toast('success', 'Server powered off.'); }
                    else { RS.fail(r); }
                }).fail(function () { RS.fail(); }).always(function () { busy($btn, false); });
            });
        });

        var start = 'overview';
        try {
            var t = new URL(window.location.href).searchParams.get('tab');
            if (t && RS.tabInit[t]) { start = t; }
        } catch (e) { /* default to overview */ }

        RS.loadTab(start);
    });

})(jQuery);
