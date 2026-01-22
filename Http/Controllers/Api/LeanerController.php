<?php

namespace App\Http\Controllers\Api;

use App\Events\CreatedLeaner;
use App\Http\Controllers\Controller;
use App\Models\Leaner;
use App\Models\Project;
use App\Models\ProjectLeaner;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Http\Request;

class LeanerController extends Controller
{
    /**
     * @OA\Post(
     *     path="/api/add-learner",
     *     tags={"leaners"},
     *     summary="Добавление ученика к проекту",
     *     security={{"bearerAuth":{}}},
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             required={"email","api_category_id"},
     *             @OA\Property(
     *                 property="email",
     *                 type="string",
     *                 description="Email ученика"
     *             ),
     *             @OA\Property(
     *                 property="api_category_id",
     *                 type="integer",
     *                 description="ID категории из API"
     *             ),
     *             @OA\Property(
     *                 property="name",
     *                 type="string",
     *                 description="Имя ученика"
     *             ),
     *             @OA\Property(
     *                 property="phone",
     *                 type="string",
     *                 description="Телефон ученика"
     *             ),
     *         ),
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Успешное добавление ученика",
     *         @OA\JsonContent(
     *            type="object",
     *            @OA\Property(
     *                property="id",
     *                type="integer",
     *                description="ID ученика в системе"
     *            ),
     *            @OA\Property(
     *                property="name",
     *                type="string",
     *                description="Имя ученика"
     *            ),
     *            @OA\Property(
     *                property="email",
     *                type="string",
     *                description="Email ученика"
     *            ),
     *         ),
     *     ),
     *     @OA\Response(
     *         response=400,
     *         description="Ошибка при добавлении"
     *     )
     * )
     */
    public function add_leaner(Request $request) {

        $leaner = Leaner::query()->where('email', '=', $request->input('email'))->first();
        $project = Project::query()->where('id', '=', $request->input('api_category_id'))->first();

        if (!$project) {
            return response()->json(['error' => 'Проект не найден.'], 404);
        }

        if ($leaner) {
            $projectLeaner = ProjectLeaner::query()
                ->where('project_id', '=', $project->id)
                ->where('leaner_id', '=', $leaner->id)
                ->first();
            if ($projectLeaner) {
                return response()->json(['error' => 'Ученик уже связан с этим проектом.'], 400);
            }
        } else {
            $password = Str::random(8);
            $leaner = new Leaner();
            $leaner->name = $request->input('name');
            $leaner->email = $request->input('email');
            $leaner->phone = $request->input('phone');
            $leaner->latest_company_id = $this->project->company_id ?? null;
            $leaner->password = Hash::make($password);
            $leaner->orig_password = $password;
            if (!$leaner->save()) {
                return response()->json(['error' => 'Ошибка при сохранении ученика.'], 500);
            }
            event(new CreatedLeaner($leaner));
        }

        if ($leaner->id) {
            $projectLeaner = new ProjectLeaner();
            $projectLeaner->project()->associate($project);
            $projectLeaner->leaner()->associate($leaner);
            $projectLeaner->save();
            return response()->json(['success' => 'Ученик успешно добавлен к проекту.']);
        }

        return response()->json(['error' => 'Неизвестная ошибка.'], 500);
    }


}
