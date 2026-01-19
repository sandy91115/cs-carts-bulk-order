{if $couriers}
    <select name="courier_id" id="courier_id" class="input-large">
        <option value="">{__("order_assignment.auto_assign")}</option>
        {foreach $couriers as $courier}
            <option value="{$courier.courier_id}">
                {$courier.name} ({__("order_assignment.available")}: {$courier.available_capacity}/{$courier.daily_capacity})
            </option>
        {/foreach}
    </select>
{else}
    <div class="alert alert-warning">
        {__("order_assignment.no_couriers_available")}
    </div>
{/if}
