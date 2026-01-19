{capture name="mainbox"}

<form action="{""|fn_url}" method="post" name="assign_form" class="form-horizontal">
    <input type="hidden" name="order_id" value="{$order.order_id}" />

    <div class="control-group">
        <label class="control-label">{__("order")}:</label>
        <div class="controls">
            <span class="strong">#{$order.order_id}</span>
        </div>
    </div>

    <div class="control-group">
        <label class="control-label">{__("customer")}:</label>
        <div class="controls">
            {$order.firstname} {$order.lastname}
        </div>
    </div>

    <div class="control-group">
        <label class="control-label">{__("shipping_address")}:</label>
        <div class="controls">
            {$order.s_address}<br/>
            {$order.s_city}, {$order.s_state} {$order.s_zipcode}
        </div>
    </div>

    <div class="control-group">
        <label class="control-label" for="courier_id">{__("order_assignment.select_courier")}:</label>
        <div class="controls">
            <select name="courier_id" id="courier_id" class="input-large" required>
                <option value="">-- {__("select")} --</option>
                {foreach $couriers as $courier}
                    <option value="{$courier.courier_id}">
                        {$courier.name} 
                        ({__("order_assignment.available")}: {$courier.available_capacity}/{$courier.daily_capacity})
                    </option>
                {/foreach}
            </select>
        </div>
    </div>

    <div class="control-group">
        <label class="control-label" for="notes">{__("notes")}:</label>
        <div class="controls">
            <textarea name="notes" id="notes" class="input-large" rows="3"></textarea>
        </div>
    </div>

    {capture name="buttons"}
        {include file="buttons/save_cancel.tpl" 
            but_name="dispatch[order_assignment.assign_single]"
            cancel_action="order_assignment.manage"}
    {/capture}
</form>

{/capture}

{include file="common/mainbox.tpl" 
    title=__("order_assignment.assign_order") 
    content=$smarty.capture.mainbox
    buttons=$smarty.capture.buttons}