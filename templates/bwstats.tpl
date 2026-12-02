{if $error != ''}
    <div class="alert alert-danger">{$error|escape:'html'}</div>
{else}
    <div class="form-row align-items-center mb-2">
        <div class="col-auto">
            <label class="col-form-label" for="statPeriod"><strong>Period</strong></label>
        </div>
        <div class="col-auto">
            <select class="form-control" id="statPeriod" name="statPeriod">
                {html_options options=$periods selected=$period}
            </select>
        </div>
        <div class="col-auto">
            <label class="col-form-label" for="statTimeZone"><strong>Timezone</strong></label>
        </div>
        <div class="col-auto">
            <select class="form-control" id="statTimeZone" name="statTimeZone">
                {foreach from=$timezones key=key item=item}
                    <option value="{$key}" {if $key == $timezone}selected{/if}>{$item.timezone}</option>
                {/foreach}
            </select>
        </div>
    </div>
    <hr>
    <div id="bwstateChart" style="width:100%; height:480px;">
        <div class="rs-empty"><i class="fas fa-spinner fa-spin"></i> Loading chart...</div>
    </div>

    {if $bandwidthUsed !== null}
        <h5 class="rs-section-title">Last 30 Days</h5>
        <dl class="rs-dl">
            <div><dt>Bandwidth Used</dt><dd>{$bandwidthUsed} GB</dd></div>
            <div><dt>Full Speed Bandwidth</dt><dd>{$bandwidthAllowed} GB</dd></div>
        </dl>
    {/if}

    <script type="text/javascript">
        window.RSPanel = window.RSPanel || {};
        window.RSPanel.tabData = {ldelim}
            chartData: {$chartData},
            chartTitle: "{$chartTitle|escape:'javascript'}"
        {rdelim};
    </script>
{/if}
