<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Leaner;
use App\Models\Project;
use App\Models\ProjectLeaner;
use App\Models\ProjectRating;
use App\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

class NotificationController extends Controller
{
    public function index(){
        $perPage = \request()->get('perPage', 15);
        $type = (int)\request()->get('type', 0);

        $user = \Auth::user();

        if($type === 1){
            $notifications = $user->unreadNotifications();
        }else{
            $notifications = $user->notifications();
        }
        $notifications = $notifications
            ->orderBy('notifications.created_at', 'desc')
            ->paginate($perPage);

        return view('notification_index', compact('user', 'type', 'perPage', 'notifications'));
    }

    public function view(Request $request, DatabaseNotification $notification){
        $user = \Auth::user();
        $result = [];
        if($notification->notifiable_id === $user->id){
            $params = app($notification->type)::getNotificationParams($notification->notifiable_id, $notification->data) ?? [];
            $result['header'] = app($notification->type)::getNotificationHeader($params) ?? '';
            $result['text'] = app($notification->type)::getNotificationText($params) ?? '';

            $notification->markAsRead();
        }
        $result['unread_count'] = $user->unreadNotifications()->count();
        return $result;

    }

    public function list_data(Request $request){
        $user = \Auth::user();
        $query = $user->notifications();
        return datatables()->of($query)
            ->setRowId('{{$id}}')
            ->addColumn('created_at_formatted', function(DatabaseNotification $notification){
                return $notification->created_at?->format('d.m.Y H:i:s');
            }, 'created_at')
            ->addColumn('header', function(DatabaseNotification $notification){
                return app($notification->type)::getNotificationHeader(app($notification->type)::getNotificationParams($notification->notifiable_id, $notification->data)) ?? '';
            }, 'header')
            ->toJson();
    }

}
