<?php

use App\Http\Controllers\Api\V1\AgendaController;
use App\Http\Controllers\Api\V1\AiReplyController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CommentController;
use App\Http\Controllers\Api\V1\ConversationController;
use App\Http\Controllers\Api\V1\CourseController;
use App\Http\Controllers\Api\V1\DiscussionAnswerController;
use App\Http\Controllers\Api\V1\DiscussionController;
use App\Http\Controllers\Api\V1\FeedController;
use App\Http\Controllers\Api\V1\FollowController;
use App\Http\Controllers\Api\V1\GroupController;
use App\Http\Controllers\Api\V1\GroupMembershipController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\MessageController;
use App\Http\Controllers\Api\V1\NoteController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\PollController;
use App\Http\Controllers\Api\V1\PostController;
use App\Http\Controllers\Api\V1\PostInteractionController;
use App\Http\Controllers\Api\V1\ReportController;
use App\Http\Controllers\Api\V1\SearchController;
use App\Http\Controllers\Api\V1\UploadController;
use App\Http\Controllers\Api\V1\UserController;
use App\Http\Middleware\RequireBearerToken;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('/health', HealthController::class)->name('health');

    Route::post('/auth/register', [AuthController::class, 'register'])
        ->middleware('throttle:auth-register')
        ->name('auth.register');

    Route::post('/auth/login', [AuthController::class, 'login'])
        ->middleware('throttle:auth-login')
        ->name('auth.login');

    Route::post('/auth/forgot-password', [AuthController::class, 'forgotPassword'])
        ->middleware('throttle:auth-recovery');
    Route::post('/auth/reset-password', [AuthController::class, 'resetPassword'])
        ->middleware('throttle:auth-recovery');

    Route::middleware(['auth:sanctum', RequireBearerToken::class, 'throttle:api-v1'])->group(function (): void {
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::get('/me', [AuthController::class, 'me']);
        Route::patch('/me', [UserController::class, 'update']);
        Route::put('/users/{userId}/follow', [FollowController::class, 'store']);
        Route::delete('/users/{userId}/follow', [FollowController::class, 'destroy']);
        Route::get('/users/suggestions', [UserController::class, 'suggestions']);
        Route::get('/users/{username}/followers', [UserController::class, 'followers']);
        Route::get('/users/{username}/following', [UserController::class, 'following']);
        Route::get('/users/{username}', [UserController::class, 'show']);
        Route::get('/feed', FeedController::class);
        Route::get('/search', SearchController::class)->middleware('throttle:search');
        Route::post('/reports', [ReportController::class, 'store']);
        Route::get('/courses', [CourseController::class, 'index']);
        Route::get('/courses/{courseId}', [CourseController::class, 'show']);
        Route::get('/courses/{courseId}/tasks', [CourseController::class, 'tasks']);
        Route::get('/courses/{courseId}/materials', [CourseController::class, 'materials']);
        Route::get('/notes', [NoteController::class, 'index']);
        Route::post('/notes', [NoteController::class, 'store']);
        Route::patch('/notes/{noteId}', [NoteController::class, 'update']);
        Route::delete('/notes/{noteId}', [NoteController::class, 'destroy']);
        Route::get('/agenda', [AgendaController::class, 'index']);
        Route::post('/agenda', [AgendaController::class, 'store']);
        Route::patch('/agenda/{agendaId}', [AgendaController::class, 'update']);
        Route::delete('/agenda/{agendaId}', [AgendaController::class, 'destroy']);
        Route::post('/uploads', [UploadController::class, 'store'])->middleware('throttle:uploads');
        Route::get('/uploads/{attachmentId}/file', [UploadController::class, 'file'])->name('uploads.file');
        Route::get('/conversations', [ConversationController::class, 'index']);
        Route::post('/conversations', [ConversationController::class, 'store']);
        Route::get('/conversations/{conversationId}/messages', [MessageController::class, 'index']);
        Route::post('/conversations/{conversationId}/messages', [MessageController::class, 'store']);
        Route::put('/conversations/{conversationId}/read', [MessageController::class, 'read']);
        Route::get('/notifications', [NotificationController::class, 'index']);
        Route::get('/notifications/unread-count', [NotificationController::class, 'count']);
        Route::put('/notifications/read-all', [NotificationController::class, 'readAll']);
        Route::put('/notifications/{notificationId}/read', [NotificationController::class, 'read']);
        Route::get('/discussions', [DiscussionController::class, 'index']);
        Route::post('/discussions', [DiscussionController::class, 'store']);
        Route::get('/discussions/{discussionId}', [DiscussionController::class, 'show']);
        Route::get('/discussions/{discussionId}/answers', [DiscussionAnswerController::class, 'index']);
        Route::post('/discussions/{discussionId}/answers', [DiscussionAnswerController::class, 'store']);
        Route::put('/discussions/{discussionId}/best-answer', [DiscussionController::class, 'bestAnswer']);
        Route::get('/groups', [GroupController::class, 'index']);
        Route::post('/groups', [GroupController::class, 'store']);
        Route::get('/groups/{groupId}', [GroupController::class, 'show']);
        Route::patch('/groups/{groupId}', [GroupController::class, 'update']);
        Route::delete('/groups/{groupId}', [GroupController::class, 'destroy']);
        Route::put('/groups/{groupId}/membership', [GroupMembershipController::class, 'store']);
        Route::delete('/groups/{groupId}/membership', [GroupMembershipController::class, 'destroy']);
        Route::put('/groups/{groupId}/requests/{userId}', [GroupMembershipController::class, 'approve']);
        Route::get('/groups/{groupId}/requests', [GroupMembershipController::class, 'requests']);
        Route::put('/groups/{groupId}/members/{userId}/role', [GroupMembershipController::class, 'updateRole']);
        Route::get('/groups/{groupId}/members', [GroupMembershipController::class, 'members']);
        Route::get('/groups/{groupId}/posts', [GroupController::class, 'posts']);
        Route::post('/groups/{groupId}/conversation', [ConversationController::class, 'groupConversation']);
        Route::post('/posts', [PostController::class, 'store']);
        Route::get('/posts', FeedController::class);
        Route::get('/posts/{postId}', [PostController::class, 'show']);
        Route::get('/posts/{postId}/ai-reply', [AiReplyController::class, 'show']);
        Route::patch('/posts/{postId}', [PostController::class, 'update']);
        Route::delete('/posts/{postId}', [PostController::class, 'destroy']);
        Route::put('/posts/{postId}/like', [PostInteractionController::class, 'like']);
        Route::delete('/posts/{postId}/like', [PostInteractionController::class, 'unlike']);
        Route::put('/posts/{postId}/bookmark', [PostInteractionController::class, 'bookmark']);
        Route::delete('/posts/{postId}/bookmark', [PostInteractionController::class, 'unbookmark']);
        Route::post('/posts/{postId}/share', [PostInteractionController::class, 'share']);
        Route::put('/posts/{postId}/poll-vote', [PollController::class, 'vote']);
        Route::get('/posts/{postId}/comments', [CommentController::class, 'index']);
        Route::post('/posts/{postId}/comments', [CommentController::class, 'store']);
        Route::patch('/comments/{commentId}', [CommentController::class, 'update']);
        Route::delete('/comments/{commentId}', [CommentController::class, 'destroy']);
        Route::put('/comments/{commentId}/like', [CommentController::class, 'like']);
        Route::delete('/comments/{commentId}/like', [CommentController::class, 'unlike']);
        Route::get('/me/posts', [PostController::class, 'myPosts']);
        Route::get('/users/{username}/posts', [PostController::class, 'userPosts']);
    });
});
