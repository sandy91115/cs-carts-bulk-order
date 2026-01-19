

{script src="js/tygh/tabs.js"}

{capture name="mainbox"}

<div class="ty-account">
    <h1 class="ty-mainbox-title">{__("order_assignment.my_assignments")}</h1>
    
    {if $assignments}
        <div class="ty-account-info">
            <h3>{__("order_assignment.todays_deliveries")}</h3>
            <p class="ty-muted">{$assignments|count} {__("orders")}</p>
        </div>
        
        <div class="ty-table-responsive-wrapper">
            <table class="ty-table ty-orders-table">
                <thead>
                    <tr>
                        <th>{__("order_id")}</th>
                        <th>{__("order_assignment.customer_name")}</th>
                        <th>{__("order_assignment.delivery_address")}</th>
                        <th>{__("phone")}</th>
                        <th>{__("total")}</th>
                        <th>{__("status")}</th>
                    </tr>
                </thead>
                <tbody>
                    {foreach $assignments as $assignment}
                        <tr>
                            <td data-th="{__("order_id")}">
                                <a href="{"orders.details?order_id=`$assignment.order_id`"|fn_url}" class="ty-orders-history__a">
                                    <bdi>#{$assignment.order_id}</bdi>
                                </a>
                            </td>
                            <td data-th="{__("order_assignment.customer_name")}">
                                <strong>{$assignment.firstname} {$assignment.lastname}</strong>
                            </td>
                            <td data-th="{__("order_assignment.delivery_address")}">
                                <div class="ty-orders-history__address">
                                    {$assignment.s_address}<br/>
                                    {$assignment.s_city}, {$assignment.s_state} {$assignment.s_zipcode}
                                </div>
                            </td>
                            <td data-th="{__("phone")}">
                                {if $assignment.phone}
                                    <a href="tel:{$assignment.phone}">{$assignment.phone}</a>
                                {else}
                                    -
                                {/if}
                            </td>
                            <td data-th="{__("total")}">
                                {include file="common/price.tpl" value=$assignment.total}
                            </td>
                            <td data-th="{__("status")}">
                                {if $assignment.status == 'C'}
                                    <span class="ty-status ty-status-success">{__("confirmed")}</span>
                                {elseif $assignment.status == 'P'}
                                    <span class="ty-status ty-status-warning">{__("pending")}</span>
                                {else}
                                    <span class="ty-status">{$assignment.status}</span>
                                {/if}
                            </td>
                        </tr>
                    {/foreach}
                </tbody>
            </table>
        </div>
        
    {else}
        <div class="ty-no-items">
            <p class="ty-no-items__text">{__("no_data")}</p>
        </div>
    {/if}
</div>

{/capture}

{include file="common/mainbox.tpl" 
    title=__("order_assignment.my_assignments") 
    content=$smarty.capture.mainbox}