<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\Controller;
use App\Models\ExpensePolicy;
use Illuminate\Http\Request;

class ExpensePolicyController extends Controller
{
    /**
     * Display corporate expense policies and monthly budget caps.
     */
    public function index()
    {
        $policies = ExpensePolicy::with('category')->get()->sortBy('category.name');
        return view('manager.expense-policies', compact('policies'));
    }

    /**
     * Update budget cap and single-claim threshold for a specific category.
     */
    public function update(Request $request, $id)
    {
        $request->validate([
            'monthly_budget_cap' => 'required|numeric|min:0',
            'max_single_claim_limit' => 'required|numeric|min:0',
            'is_active' => 'required|boolean',
            'description' => 'nullable|string|max:255',
            'validity_days' => 'sometimes|required|integer|min:1|max:3660',
            'date_violation_action' => 'sometimes|required|in:warn,block,ignore',
        ]);

        $policy = ExpensePolicy::findOrFail($id);
        $policy->update([
            'monthly_budget_cap' => $request->input('monthly_budget_cap'),
            'max_single_claim_limit' => $request->input('max_single_claim_limit'),
            'is_active' => (bool) $request->input('is_active'),
            'description' => $request->input('description'),
            'validity_days' => $request->input('validity_days', $policy->validity_days ?? config('claims.validity_days')),
            'date_violation_action' => $request->input('date_violation_action', $policy->date_violation_action ?? config('claims.date_violation_action')),
        ]);

        return redirect()->back()->with('success', "Policy parameters for '{$policy->category->name}' updated successfully.");
    }

    /**
     * Delete an expense policy.
     */
    public function destroy($id)
    {
        $policy = ExpensePolicy::findOrFail($id);
        $categoryName = $policy->category->name ?? 'Unknown Category';
        
        $policy->delete();

        return redirect()->back()->with('success', "Expense policy for '{$categoryName}' deleted successfully.");
    }
}