<?php

namespace Tests\Feature;

use App\Attendance;
use App\Student;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SmokeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed('DatabaseSeeder');
    }

    private function actingAsRole($role)
    {
        return $this->actingAs(User::where('email', strtolower($role).'@mail.com')->firstOrFail());
    }

    private function assertPagesLoad(array $urls)
    {
        foreach ($urls as $url) {
            $this->assertSame(200, $this->get($url)->getStatusCode(), $url);
        }
    }

    public function testLoginAndLogout()
    {
        $this->get('/login')->assertStatus(200);
        $this->get('/home')->assertRedirect('/login');
        $this->post('/login', ['email' => 'admin@mail.com', 'password' => 'wrong'])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->post('/login', ['email' => 'admin@mail.com', 'password' => 'codeastro.com'])->assertRedirect('/home');
        $this->assertAuthenticated();
        $this->post('/logout');
        $this->assertGuest();
    }

    public function testAdminPagesLoad()
    {
        $this->actingAsRole('Admin');
        $this->post('/subject', ['name' => 'Math', 'subject_code' => 101, 'teacher_id' => 1, 'description' => 'Numbers']);
        $this->assertPagesLoad([
            '/home', '/profile', '/profile/edit',
            '/roles-permissions', '/role-create', '/role-edit/1', '/permission-create',
            '/assignrole', '/assignrole/create', '/assignrole/1/edit',
            '/classes', '/classes/create', '/classes/1/edit', '/assign-subject-to-class/1',
            '/subject', '/subject/create', '/subject/1/edit',
            '/teacher', '/teacher/create', '/teacher/1/edit',
            '/parents', '/parents/create', '/parents/1/edit',
            '/student', '/student/create', '/student/1/edit', '/student/1',
            '/attendance',
        ]);
    }

    public function testEachRoleSeesOnlyItsOwnPages()
    {
        $this->actingAsRole('Teacher')->assertPagesLoad(['/home', '/attendance-create/1']);
        $this->get('/teacher')->assertStatus(403);
        $this->actingAsRole('Parent')->assertPagesLoad(['/home']);
        $this->get('/teacher')->assertStatus(403);
        $this->actingAsRole('Student')->assertPagesLoad(['/home']);
        $this->get('/teacher')->assertStatus(403);
    }

    public function testAdminCanCreateUpdateAndDelete()
    {
        $this->actingAsRole('Admin');
        $student = [
            'name' => 'New Student', 'email' => 'new@mail.com', 'password' => 'password1',
            'parent_id' => 1, 'class_id' => 1, 'roll_number' => 2, 'gender' => 'female', 'phone' => '123',
            'dateofbirth' => '2010-01-01', 'current_address' => 'A', 'permanent_address' => 'B',
        ];
        $this->post('/student', $student)->assertSessionHasNoErrors()->assertRedirect('/student');
        $created = Student::where('roll_number', 2)->firstOrFail();
        $this->assertTrue($created->user->hasRole('Student'));
        $this->post('/student', ['email' => 'other@mail.com'] + $student)->assertSessionHasErrors('roll_number');
        $this->put('/student/'.$created->id, ['name' => 'Renamed'] + $student)->assertSessionHasNoErrors();
        $this->assertSame('Renamed', $created->user->fresh()->name);
        $this->delete('/student/'.$created->id);
        $this->assertNull(Student::find($created->id));

        $this->post('/permission-store', ['name' => 'edit marks', 'selectedroles' => ['Teacher']])->assertStatus(200);
        $this->assertTrue(Role::findByName('Teacher')->hasPermissionTo('edit marks'));
        $this->post('/role-store', ['name' => 'Clerk', 'selectedpermissions' => ['edit marks']])->assertRedirect('/roles-permissions');
        $this->assertTrue(Role::findByName('Clerk')->hasPermissionTo('edit marks'));
    }

    public function testAttendanceFlow()
    {
        $this->actingAsRole('Teacher')->post('/attendance', [
            'class_id' => 1, 'teacher_id' => 1, 'attendences' => [1 => 'present'],
        ])->assertSessionHasNoErrors();
        $this->assertSame(1, Attendance::count());
        $this->actingAsRole('Parent')->assertPagesLoad(['/attendance/1']);
        $this->actingAsRole('Student')->assertPagesLoad(['/home']);
        $this->actingAsRole('Admin')->assertPagesLoad(['/attendance?type=class&month='.date('m')]);
    }

    public function testListsPaginate()
    {
        for ($i = 0; $i < 12; $i++) {
            User::create(['name' => "User $i", 'email' => "u$i@mail.com", 'password' => 'x']);
        }
        $this->actingAsRole('Admin')->get('/assignrole')->assertStatus(200)->assertSee('page=2', false);
    }
}
