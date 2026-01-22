<?php

namespace App\Http\Controllers\Admin\ContentTypes;

use App\Http\Controllers\ScormManager;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Peopleaps\Scorm\Exception\InvalidScormArchiveException;
use Peopleaps\Scorm\Exception\StorageNotFoundException;
use TCG\Voyager\Http\Controllers\ContentTypes\File;

class CourseFiles extends File
{
    /**
     * @return string
     */
    public function handleCourse(ScormManager $scormManager, $data)
    {
        $scormFiles = $data->{$this->row->field};

        if (!$this->request->hasFile($this->row->field)) {
            return $scormFiles ?? null;
        }

        $files = Arr::wrap($this->request->file($this->row->field));

        if(!is_array($scormFiles)){ $scormFiles = []; }
        $prev_scroms = array_values($scormFiles);

        foreach ($files as $locale=>$file) {
            try {
                $scorm = $scormManager->uploadScormArchive($file, $prev_scroms);
                $scormFiles[$locale] = $scorm->id;
            } catch (InvalidScormArchiveException $ex) {
                Log::error($ex);
                return ['error' => $ex->getMessage()];
            } catch (\Throwable $e) {
                Log::error($e);
                return ['error' => $e->getMessage()];
            }

            /*$filename = $this->generateFileName($file, $path);
            $file->storeAs(
                $path,
                $filename.'.'.$file->getClientOriginalExtension(),
                config('voyager.storage.disk', 'public')
            );

            array_push($filesPath, [
                'download_link' => $path.$filename.'.'.$file->getClientOriginalExtension(),
                'original_name' => $file->getClientOriginalName(),
            ]);*/
        }

        return $scormFiles ?? null;
    }
}
