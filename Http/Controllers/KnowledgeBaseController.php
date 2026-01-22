<?php

namespace App\Http\Controllers;

use App\Jobs\LeanerCertificateAdd;
use App\Jobs\LeanerScoreAdd;
use App\Models\Company;
use App\Models\Course;
use App\Models\GameBadge;
use App\Models\GameLeanerScore;
use App\Models\GameScore;
use App\Models\KnowledgeBaseFolder;
use App\Models\KnowledgeBaseMaterial;
use App\Models\Leaner;
use App\Models\Project;
use App\Models\ProjectCertificate;
use App\Models\ProjectFolder;
use App\Models\ProjectLeaner;
use App\Models\ProjectLeanerCertificate;
use App\Models\ProjectLeanerCourseAnswer;
use App\Models\ProjectLeanerSheetStatus;
use App\Models\ProjectLeanerTestTimer;
use App\Models\ProjectRating;
use App\Models\ProjectSheet;
use App\Models\Test;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use mikehaertl\pdftk\Pdf;

class KnowledgeBaseController extends Controller
{
    public function index(Request $request, $id = null){
        /*$projects = KnowledgeBaseMaterial::query()
            ->with(['project', 'project.company'])
            ->join('projects', 'projects.id', '=', 'project_leaners.project_id')
            ->where('leaner_id', '=', \Auth::id() ?? 0)
            ->orderBy('projects.updated_at', 'desc');
        $search_text = \request()->get('search', '');
        if($search_text){
            $project_ids = Project::whereTranslation('name', 'LIKE', '%'.$search_text.'%')->pluck('id')->toArray();
            $projects->whereIn('project_leaners.project_id', $project_ids);
        }
        $projects = $projects->get();*/

        $company_id = auth()->user()->latest_company_id ?? 0;

        $curr_folder = $id ? KnowledgeBaseFolder::where('id', $id)->first() : null;

        $folders = KnowledgeBaseFolder::where('parent_id', $id ?? 0 )
            ->where('company_id', $company_id);
        $materials = KnowledgeBaseMaterial::where('folder_id', $id ?? null)
            //->with(['leaners', 'user'])
            ->where('company_id', $company_id);

        $search_text = $request->get('search', '');
        if($search_text){
            $folders->where('name', 'LIKE', '%'.$search_text.'%');
            $materials->where('name', 'LIKE', '%'.$search_text.'%');
        }
        $folders = $folders->get();
        $materials = $materials->get();

        return view('knowledge-base.index', compact('materials', 'folders', 'search_text', 'curr_folder'));
    }

    public function view(Request $request, KnowledgeBaseMaterial $material){
        return view('knowledge-base.view', compact('material'));
    }

}
