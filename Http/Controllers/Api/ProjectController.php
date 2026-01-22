<?php

namespace App\Http\Controllers\Api;

use App\Events\CreatedLeaner;
use App\Imports\ProjectLeanersImport;
use App\Jobs\GoogleMeetEventDelete;
use App\Jobs\GoogleMeetEventUpdate;
use App\Models\Certificate;
use App\Models\Company;
use App\Models\Leaner;
use App\Models\Project;
use App\Models\ProjectCertificate;
use App\Models\ProjectFolder;
use App\Models\ProjectLeaner;
use App\Models\ProjectRating;
use App\Models\ProjectSheet;
use Carbon\Carbon;
use Faker\Core\Number;
use GuzzleHttp\Promise\Create;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Intervention\Image\Constraint;
use Intervention\Image\Facades\Image as InterventionImage;
use Maatwebsite\Excel\Excel;
use TCG\Voyager\Facades\Voyager;
use TCG\Voyager\Http\Controllers\Controller;
use TCG\Voyager\Http\Controllers\VoyagerMediaController as BaseVoyagerMediaController;
use Exception;

class ProjectController extends Controller
{
    /**
     * @OA\Get(
     *     path="/api/projects",
     *     tags={"projects"},
     *     summary="Получить список курсов",
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(
     *         name="company",
     *         in="query",
     *         description="Filter by course",
     *         required=true,
     *         @OA\Schema(type="string")
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Успешный ответ",
     *         @OA\JsonContent(
     *            type="array",
     *            @OA\Items(ref="#/components/schemas/Project")
     *         ),
     *     ),
     *     @OA\Response(
     *         response=404,
     *         description="Not Found"
     *     )
     * )
     * @OA\Schema(
     *     schema="Project",
     *     type="object",
     *     @OA\Property(
     *         property="id",
     *         type="integer",
     *         description="ID главного меню"
     *     ),
     *     @OA\Property(
     *         property="title",
     *         type="string",
     *         description="Заголовок"
     *     ),
     * )
     */
    public function projects(Request $request)
    {
        $company = $request->input('company');
        $company = Company::query()->where(['name'=> $company])->first();
        return  response()->json(
            Project::query()->where(['company_id' => $company->id])->get()
        );
    }
}
