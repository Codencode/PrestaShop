{*
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 *}
<div class="col" id="customermergetest-records">
  <div class="card">
    <h3 class="card-header">Customer merge test records</h3>
    <div class="card-body">
      {if $customerMergeTest.records}
        <table class="table">
          <thead>
            <tr>
              <th scope="col">Record ID</th>
              <th scope="col">Customer ID</th>
              <th scope="col">Test value</th>
            </tr>
          </thead>
          <tbody>
            {foreach $customerMergeTest.records as $record}
              <tr>
                <td>{$record.id_customermergetest_record|intval}</td>
                <td>{$record.id_customer|intval}</td>
                <td>{$record.test_value|escape:'html':'UTF-8'}</td>
              </tr>
            {/foreach}
          </tbody>
        </table>
      {else}
        <p>No test records for this customer.</p>
      {/if}

      {if $customerMergeTest.action}
        <form method="post" action="{$customerMergeTest.action|escape:'html':'UTF-8'}">
          <input type="hidden" name="record_token" value="{$customerMergeTest.token|escape:'html':'UTF-8'}">
          <div class="form-group">
            <label for="customermergetest-value">Test value</label>
            <input id="customermergetest-value" type="text" name="test_value" class="form-control" maxlength="{$customerMergeTest.maxLength|intval}" required>
          </div>
          <button type="submit" class="btn btn-primary" id="customermergetest-add">Add test record</button>
        </form>
      {/if}
    </div>
  </div>
</div>
