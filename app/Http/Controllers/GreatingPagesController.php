<?php

namespace App\Http\Controllers;

use App\Models\City;
use App\Models\Neighborhood;
use App\Models\Group;
use App\Models\Meeting;
use App\Models\ServiceBody;
use App\Models\Transaction;
use App\Models\User;
use App\Models\CommitteeReport;
use App\Models\CustomForm;
use App\Models\ServiceCommittee;
use App\Models\CalendarEvent;
use App\Models\ChangeRequest;
use App\Traits\EventRecurrenceTrait;
use Illuminate\Http\Request;

class GreatingPagesController extends Controller
{
    use EventRecurrenceTrait;

    public function dashboard() {
        
        $user = auth()->user();

        $showNewAdditionsCard = false;
        $newGroupsCount = 0;
        $newMeetingsCount = 0;

        if ($user) {
            $isSuperAdmin = $user->hasRole('super admin');
            $isRsc = $user->hasRole('rsc');
            $isServiceBody = $user->hasRole('ServiceBody');
            
            $committee = ServiceCommittee::where('user_id', $user->id)
                ->orWhere('email', $user->email)
                ->first();
            $isCommittee = !empty($committee);

            if ($isSuperAdmin || $isRsc || $isCommittee || $isServiceBody) {
                $showNewAdditionsCard = true;
                
                $groupsQuery = Group::where('created_at', '>=', now()->startOfMonth());
                $meetingsQuery = Meeting::where('created_at', '>=', now()->startOfMonth());
                
                if ($isServiceBody && $user->service_body_id) {
                    $sbId = $user->service_body_id;
                    $groupsQuery->where('service_body_id', $sbId);
                    $meetingsQuery->whereHas('group', function($q) use ($sbId) {
                        $q->where('service_body_id', $sbId);
                    });
                }
                
                $newGroupsCount = $groupsQuery->count();
                $newMeetingsCount = $meetingsQuery->count();
            }
        }
        
        // Calculate reportsCount based on permissions
        $reportsQuery = CommitteeReport::query();
        if ($user) {
            if ($user->hasRole('super admin')) {
                $reportsQuery->whereIn('status', ['draft', 'submitted', 'approved']);
            } elseif ($user->hasRole('rsc')) {
                $reportsQuery->whereIn('status', ['submitted', 'approved']);
            } elseif ($user->hasRole('ServiceBody') || $user->hasRole('gsr')) {
                $reportsQuery->where('status', 'approved');
            } else {
                $committee = ServiceCommittee::where('user_id', $user->id)
                    ->orWhere('email', $user->email)
                    ->first();
                if ($committee) {
                    $reportsQuery->where('service_committee_id', $committee->id);
                } else {
                    $reportsQuery->where('status', 'approved');
                }
            }
        } else {
            $reportsQuery->where('status', 'approved');
        }
        $reportsCount = $reportsQuery->count();

        // Calculate customFormsCount based on permissions
        $customFormsQuery = CustomForm::query();
        if ($user && ($user->hasRole('super admin') || $user->hasRole('rsc'))) {
            // RSC/super admins can see all forms
        } elseif ($user) {
            $customFormsQuery->where('user_id', $user->id);
        } else {
            $customFormsQuery->where('id', 0);
        }
        $customFormsCount = $customFormsQuery->count();

        $showUsersCard = false;
        $usersCount = 0;
        if ($user) {
            if ($user->hasRole('super admin') || $user->hasRole('rsc')) {
                $usersCount = User::count();
                $showUsersCard = true;
            } elseif ($user->hasRole('ServiceBody')) {
                $usersCount = User::where('service_body_id', $user->service_body_id)->count();
                $showUsersCard = true;
            }
        }
        $agendas = collect();

        if ($user && $user->hasRole('ServiceBody') && $user->service_body_id) {
            $sbId = $user->service_body_id;
            
            $groupsCount = Group::inPersonOnly()->where('service_body_id', $sbId)->count();
            
            $meetingsCount = Meeting::countDistinctSlots(
                Meeting::inPersonOnly()->whereHas('group', function($q) use ($sbId) {
                    $q->where('service_body_id', $sbId);
                })
            );

            $neighborhoodsCount = Neighborhood::whereHas('groups', function($q) use ($sbId) {
                $q->where('service_body_id', $sbId);
            })->count();

            if ($user->serviceBody) {
                $agendas = $user->serviceBody->agendas()->orderBy('agenda_date', 'desc')->get();
            }
        } else {
            $meetingsCount = Meeting::countDistinctSlots(Meeting::inPersonOnly());
            $groupsCount = Group::inPersonOnly()->count();
            $neighborhoodsCount = Neighborhood::count();
        }

        // transactions:
        /** @var \Illuminate\Pagination\LengthAwarePaginator $transactions */
        $transactions = Transaction::with('user')->latest()->paginate(4);

        // Augment the paginated collection with `group_name`
        $transactions->through(function ($transaction) {
            if ($transaction->model === 'Meeting' && isset($transaction->details['group_id'])) {
                $group = Group::find($transaction->details['group_id']);
                $transaction->group_name = $group ? $group->name : 'N/A';
            }
            return $transaction;
        });

        $windowStart = now()->startOfDay();
        $windowEnd = now()->endOfYear();
        $baseEvents = CalendarEvent::where('start', '<=', $windowEnd)->get();
        $eventsCount = 0;
        foreach ($baseEvents as $event) {
            $eventsCount += count($this->generateOccurrences($event, $windowStart, $windowEnd));
        }

        $pdfDownloadsCount = 0;
        if ($user && $user->hasRole('super admin')) {
            $pdfDownloadsCount = Transaction::where('model', 'PDF')
                ->where('operation', 'download')
                ->where('created_at', '>=', now()->startOfMonth())
                ->count();
        }

        $changeRequestsCount = ChangeRequest::where('created_at', '>=', now()->startOfMonth())->count();

        $subscribersCount = 0;
        if ($user && $user->hasRole('super admin')) {
            $subscribersCount = \Mydnic\Subscribers\Subscriber::count();
        }

        return view('dashborad', [
            'meetingsCount'     => $meetingsCount,
            'groupsCount'       => $groupsCount,
            'neighborhoodsCount'=> $neighborhoodsCount,
            'subscribersCount'  => $subscribersCount,
            'usersCount'        => $usersCount,
            'transactions'      => $transactions,
            'agendas'           => $agendas,
            'reportsCount'      => $reportsCount,
            'customFormsCount'  => $customFormsCount,
            'eventsCount'       => $eventsCount,
            'pdfDownloadsCount' => $pdfDownloadsCount,
            'showNewAdditionsCard' => $showNewAdditionsCard,
            'newGroupsCount'    => $newGroupsCount,
            'newMeetingsCount'  => $newMeetingsCount,
            'changeRequestsCount' => $changeRequestsCount,
            'showUsersCard'     => $showUsersCard,
        ]);
    }
}
