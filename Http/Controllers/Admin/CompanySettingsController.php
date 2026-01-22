<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Constraint;
use Intervention\Image\Facades\Image as InterventionImage;
use TCG\Voyager\Facades\Voyager;

class CompanySettingsController extends Controller
{
    /**
     * Get the guard to be used during authentication.
     *
     * @return \Illuminate\Contracts\Auth\StatefulGuard
     */
    protected function guard()
    {
        return Auth::guard(app('VoyagerGuard'));
    }

    public function index(){
        $this->authorize('browse_company-settings');

        //$isProjectManager = auth()->user()->hasRole('projectManager');
        $company = auth()->user()->company;
        $settings = $company?->settings ?? [];

        return Voyager::view('admin.company-settings.index', compact('company', 'settings'));
    }

    public function update(Request $request){
        $this->authorize('browse_company-settings');

        $company = auth()->user()->company;
        if(empty($company)) {
            return back()->with([
                'message'    => 'У пользователя не определена компания',
                'alert-type' => 'error',
            ]);
        }

        $settings = $company->settings ?? [];

        $path = 'companies'.DIRECTORY_SEPARATOR.$company->id.DIRECTORY_SEPARATOR;

        $files_settings = [
            'logo',
            'login_image',
            'project_bg',
            'profile_bg'
        ];

        foreach ($files_settings as $key){
            if($request->hasFile($key)){
                if(!empty($settings[$key])){
                    $disk = Storage::disk(config('voyager.storage.disk'));
                    if($disk->fileExists($settings[$key])){
                        $disk->delete($settings[$key]);
                    }
                    unset($settings[$key]);
                }
                $file = $request->file($key);
                $filename = $key.'_'.Str::random(20);
                //$image = InterventionImage::make($file)->orientate();
                $fullPath = $path.$filename.'.'.$file->getClientOriginalExtension();
                $file->storeAs($path,
                    $filename.'.'.$file->getClientOriginalExtension(),
                    config('voyager.storage.disk', 'public'));
                //Storage::disk(config('voyager.storage.disk'))->put($fullPath, (string) $image, 'public');
                $settings[$key] = $fullPath;
            }
        }

        $settings['main_color'] = $request->input('main_color', '#ef4153');
        $settings['hide_rating'] = $request->input('hide_rating', 0);

        $company->settings = $settings;
        $company->save();

        Cache::forget('company_settings_'.$company->id);

        return back()->with([
            'message'    => __('voyager::settings.successfully_saved'),
            'alert-type' => 'success',
        ]);
    }

    public function delete_image(Request $request, $key){
        $company = auth()->user()->company;
        if(empty($company)) {
            return back()->with([
                'message'    => 'У пользователя не определена компания',
                'alert-type' => 'error',
            ]);
        }

        $settings = $company->settings ?? [];

        if(!empty($settings[$key])){
            $disk = Storage::disk(config('voyager.storage.disk'));
            if($disk->fileExists($settings[$key])){
                $disk->delete($settings[$key]);
            }
            unset($settings[$key]);
        }

        $company->settings = $settings;
        $company->save();

        Cache::forget('company_settings_'.$company->id);

        return back()->with([
            'message'    => __('voyager::media.image_removed'),
            'alert-type' => 'success',
        ]);
    }
}
