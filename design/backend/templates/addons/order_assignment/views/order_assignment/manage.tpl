

{capture name="mainbox"}

<form action="{""|fn_url}" method="post" name="order_assignment_form" id="order_assignment_form">

{capture name="sidebar"}
    <div class="sidebar-row">
        <h6>{__("search")}</h6>
        <div class="control-group">
            <label class="control-label" for="city">{__("city")}</label>
            <div class="controls">
                <input type="text" name="city" id="city" value="{$search.city}" class="input-medium" />
            </div>
        </div>
        
        <div class="control-group">
            <label class="control-label" for="state">{__("state")}</label>
            <div class="controls">
                <input type="text" name="state" id="state" value="{$search.state}" class="input-medium" />
            </div>
        </div>
        
        <div class="buttons-container">
            {include file="buttons/search.tpl" but_name="dispatch[order_assignment.manage]"}
        </div>
    </div>
{/capture}

<div class="items-container" id="orders_list">
    {if $orders}
        <div class="table-responsive-wrapper">
            <table class="table table-middle table--relative table-responsive">
                <thead data-ca-bulkedit-default-object="true" data-ca-bulkedit-component="defaultObject">
                    <tr>
                        <th class="left mobile-hide" width="5%">
                            <input type="checkbox" 
                                   class="bulkedit-toggler cm-check-items" 
                                   data-ca-bulkedit-toggler="true" 
                                   name="check_all" />
                        </th>
                        <th width="10%">{__("order_id")}</th>
                        <th width="15%">{__("order_assignment.customer_name")}</th>
                        <th width="20%">{__("order_assignment.shipping_address")}</th>
                        <th width="10%">{__("order_assignment.order_value")}</th>
                        <th width="12%">{__("date")}</th>
                        <th width="10%">{__("status")}</th>
                        <th width="18%" class="right">{__("actions")}</th>
                    </tr>
                </thead>
                <tbody>
                    {foreach $orders as $order}
                        <tr class="cm-row-item">
                            <td class="left mobile-hide">
                                <input type="checkbox" 
                                       name="order_ids[]" 
                                       value="{$order.order_id}" 
                                       class="cm-item cm-item-status-{$order.status|lower}" 
                                       data-ca-bulkedit-toggler-element="true" />
                            </td>
                            <td data-th="{__("order_id")}">
                                <a href="{"orders.details?order_id=`$order.order_id`"|fn_url}" class="underlined">
                                    #{$order.order_id}
                                </a>
                            </td>
                            <td data-th="{__("order_assignment.customer_name")}">
                                {$order.firstname} {$order.lastname}
                            </td>
                            <td data-th="{__("order_assignment.shipping_address")}">
                                <div class="nowrap">
                                    {$order.s_address|default:"-"}
                                </div>
                                <div class="muted">
                                    {$order.s_city}, {$order.s_state} {$order.s_zipcode}
                                </div>
                            </td>
                            <td data-th="{__("order_assignment.order_value")}">
                                {include file="common/price.tpl" value=$order.total}
                            </td>
                            <td data-th="{__("date")}">
                                {$order.timestamp|date_format:"%d %b %Y"}
                                <p class="muted">{$order.timestamp|date_format:"%H:%M"}</p>
                            </td>
                            <td data-th="{__("status")}">
                                {include file="common/status.tpl" status=$order.status display="view" name=""}
                            </td>
                            <td class="right" data-th="{__("actions")}">
                                <div class="hidden-tools">
                                    <a href="{"order_assignment.assign?order_id=`$order.order_id`"|fn_url}" 
                                       class="btn btn-sm">
                                        {__("order_assignment.assign")}
                                    </a>
                                </div>
                            </td>
                        </tr>
                    {/foreach}
                </tbody>
            </table>
        </div>

        {include file="common/pagination.tpl" search=$search}
        
    {else}
        <p class="no-items">{__("no_data")}</p>
    {/if}
</div>

{capture name="buttons"}
    {if $orders}
        {capture name="tools_list"}
            <li>
                <button type="button" 
                        class="btn cm-process-items cm-submit" 
                        data-ca-target-form="order_assignment_form"
                        data-ca-dispatch="dispatch[order_assignment.bulk_assign]"
                        form="order_assignment_form">
                    <i class="icon-ok"></i>
                    {__("order_assignment.assign_selected")}
                </button>
            </li>
        {/capture}
        {dropdown content=$smarty.capture.tools_list}
    {/if}
{/capture}

{capture name="adv_buttons"}
    <a href="{"order_assignment.history"|fn_url}" class="btn">
        <i class="icon-list"></i>
        {__("order_assignment.assignment_history")}
    </a>
    <a href="{"couriers.manage"|fn_url}" class="btn">
        <i class="icon-user"></i>
        {__("order_assignment.manage_couriers")}
    </a>
{/capture}

</form>

{* Bulk Assignment Modal *}
<div id="bulk_assign_modal" class="hidden" title="{__("order_assignment.bulk_assignment")}">
    <form action="{""|fn_url}" method="post" name="bulk_assign_form" class="form-horizontal">
        <input type="hidden" name="order_ids" id="bulk_order_ids" value="" />
        
        <div class="control-group">
            <label class="control-label" for="courier_id">{__("order_assignment.select_courier")}</label>
            <div class="controls">
                <select name="courier_id" id="courier_id" class="input-large">
                    <option value="">{__("order_assignment.auto_assign")}</option>
                    {foreach $couriers as $courier}
                        <option value="{$courier.courier_id}">
                            {$courier.name} ({$courier.available_capacity}/{$courier.daily_capacity} {__("order_assignment.available_capacity")})
                        </option>
                    {/foreach}
                </select>
            </div>
        </div>
        
        <div class="control-group">
            <label class="control-label" for="notes">{__("notes")}</label>
            <div class="controls">
                <textarea name="notes" id="notes" class="input-large" rows="3"></textarea>
            </div>
        </div>
        
        <div class="buttons-container">
            {include file="buttons/button.tpl" 
                but_text=__("order_assignment.assign") 
                but_role="submit" 
                but_name="dispatch[order_assignment.bulk_assign]"
                but_meta="btn-primary"}
        </div>
    </form>
</div>

<script type="text/javascript">
(function(_, $) {
    $(document).on('click', '.cm-process-items', function() {
        var checkedOrders = $('input[name="order_ids[]"]:checked');
        
        if (checkedOrders.length === 0) {
            $.ceNotification('show', {
                type: 'E',
                title: _.tr('error'),
                message: _.tr('order_assignment.no_orders_selected')
            });
            return false;
        }
        
        var orderIds = [];
        checkedOrders.each(function() {
            orderIds.push($(this).val());
        });
        
        $('#bulk_order_ids').val(orderIds.join(','));
        
        $.ceDialog('get_object', '#bulk_assign_modal').ceDialog('open');
        
        return false;
    });
}(Tygh, Tygh.$));
</script>

{/capture}

{include file="common/mainbox.tpl" 
    title=__("order_assignment.unassigned_orders") 
    content=$smarty.capture.mainbox 
    sidebar=$smarty.capture.sidebar
    buttons=$smarty.capture.buttons
    adv_buttons=$smarty.capture.adv_buttons}