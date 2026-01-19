

{capture name="mainbox"}

{if $batch_history}
    {* Detailed Batch View *}
    <div class="well">
        <h3>{__("order_assignment.batch_id")}: {$batch_id}</h3>
        
        <table class="table table-condensed">
            <tr>
                <td width="30%"><strong>{__("order_assignment.total_orders")}:</strong></td>
                <td>{$batch_history.summary.total}</td>
            </tr>
            <tr>
                <td><strong>{__("order_assignment.assigned_orders")}:</strong></td>
                <td class="text-success"><strong>{$batch_history.summary.confirmed}</strong></td>
            </tr>
            <tr>
                <td><strong>{__("pending")}:</strong></td>
                <td class="text-warning"><strong>{$batch_history.summary.pending}</strong></td>
            </tr>
            <tr>
                <td><strong>{__("order_assignment.failed_orders")}:</strong></td>
                <td class="text-danger"><strong>{$batch_history.summary.failed}</strong></td>
            </tr>
        </table>
    </div>

    <h4>{__("details")}</h4>
    <div class="table-responsive-wrapper">
        <table class="table table-striped table-bordered">
            <thead>
                <tr>
                    <th>{__("order_id")}</th>
                    <th>{__("courier")}</th>
                    <th>{__("city")}</th>
                    <th>{__("total")}</th>
                    <th>{__("status")}</th>
                    <th>{__("date")}</th>
                </tr>
            </thead>
            <tbody>
                {foreach $batch_history.assignments as $assignment}
                    <tr>
                        <td>
                            <a href="{"orders.details?order_id=`$assignment.order_id`"|fn_url}" class="underlined">
                                #{$assignment.order_id}
                            </a>
                        </td>
                        <td>{$assignment.courier_name|default:"-"}</td>
                        <td>{$assignment.s_city}, {$assignment.s_state}</td>
                        <td>{include file="common/price.tpl" value=$assignment.total}</td>
                        <td>
                            {if $assignment.status == 'C'}
                                <span class="label label-success">{__("confirmed")}</span>
                            {elseif $assignment.status == 'P'}
                                <span class="label label-warning">{__("pending")}</span>
                            {elseif $assignment.status == 'F'}
                                <span class="label label-danger">{__("failed")}</span>
                            {else}
                                <span class="label">{$assignment.status}</span>
                            {/if}
                        </td>
                        <td>{$assignment.created_at|date_format:"%d %b %Y %H:%M"}</td>
                    </tr>
                {/foreach}
            </tbody>
        </table>
    </div>

{elseif $batches}
    {* Batch List View *}
    <div class="table-responsive-wrapper">
        <table class="table table-middle table-striped">
            <thead>
                <tr>
                    <th width="25%">{__("order_assignment.batch_id")}</th>
                    <th width="15%">{__("order_assignment.total_orders")}</th>
                    <th width="15%">{__("order_assignment.assigned_orders")}</th>
                    <th width="20%">{__("date")}</th>
                    <th width="25%" class="right">{__("actions")}</th>
                </tr>
            </thead>
            <tbody>
                {foreach $batches as $batch}
                    <tr>
                        <td>
                            <code>{$batch.batch_id}</code>
                        </td>
                        <td>
                            <span class="badge badge-info">{$batch.total_orders}</span>
                        </td>
                        <td>
                            <span class="badge badge-success">{$batch.assigned}</span>
                        </td>
                        <td>
                            {$batch.created_at|date_format:"%d %b %Y"}
                            <p class="muted">{$batch.created_at|date_format:"%H:%M"}</p>
                        </td>
                        <td class="right">
                            <a href="{"order_assignment.history?batch_id=`$batch.batch_id`"|fn_url}" 
                               class="btn btn-sm">
                                <i class="icon-eye-open"></i>
                                {__("order_assignment.view_details")}
                            </a>
                        </td>
                    </tr>
                {/foreach}
            </tbody>
        </table>
    </div>
    
{else}
    <p class="no-items">{__("no_data")}</p>
{/if}

{capture name="adv_buttons"}
    <a href="{"order_assignment.manage"|fn_url}" class="btn">
        <i class="icon-arrow-left"></i>
        {__("back")}
    </a>
{/capture}

{/capture}

{include file="common/mainbox.tpl" 
    title=__("order_assignment.assignment_history") 
    content=$smarty.capture.mainbox
    adv_buttons=$smarty.capture.adv_buttons}